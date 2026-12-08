<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Request;
use App\Models\PaymentOrder;
use App\Models\SepayTransaction;
use App\Models\SubscriptionPlan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BillingService;
use App\Services\SepayWebhookService;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$suffix = bin2hex(random_bytes(5));
$previousEnvKey = $_ENV['SEPAY_WEBHOOK_API_KEY'] ?? null;
$_ENV['SEPAY_WEBHOOK_API_KEY'] = 'smoke-secret-' . $suffix;

$app = Application::boot(base_path());
$db = $app->db();
$userId = null;
$superAdminId = null;
$basicPlanId = null;
$proPlanId = null;
$createdOrderIds = [];
$createdSepayIds = [];
$previousSettings = [];

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $settingsModel = new SystemSetting();
    $previousSettings = $settingsModel->allAsMap();
    $settingsModel->saveMany([
        'billing_enabled' => '1',
        'sepay_bank_code' => 'MB',
        'sepay_account_number' => '0987654321',
        'sepay_account_name' => 'TEST ACCOUNT',
        'sepay_order_prefix' => 'TS',
        'billing_order_ttl_minutes' => '30',
    ]);

    $now = gmdate('Y-m-d H:i:s');
    $superAdminId = $db->insert('users', [
        'name' => 'Billing Super Smoke',
        'email' => 'billing-super-' . $suffix . '@example.test',
        'password_hash' => password_hash($suffix, PASSWORD_DEFAULT),
        'role' => 'super_admin',
        'status' => 'active',
        'subscription_expires_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $plansModel = new SubscriptionPlan();
    $basicPlanId = $plansModel->create([
        'code' => 'SMK_BASIC_' . strtoupper($suffix),
        'name' => 'Smoke Basic',
        'description' => 'Basic test plan',
        'price_vnd' => 100000,
        'duration_days' => 30,
        'max_telegram_accounts' => 2,
        'max_schedule_jobs' => 10,
        'is_active' => 1,
        'sort_order' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $proPlanId = $plansModel->create([
        'code' => 'SMK_PRO_' . strtoupper($suffix),
        'name' => 'Smoke Pro',
        'description' => 'Pro test plan',
        'price_vnd' => 200000,
        'duration_days' => 30,
        'max_telegram_accounts' => 10,
        'max_schedule_jobs' => 50,
        'is_active' => 1,
        'sort_order' => 2,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $basicPlan = $plansModel->find($basicPlanId);
    $proPlan = $plansModel->find($proPlanId);
    $assert($basicPlan !== null && $proPlan !== null, 'Failed to create test plans');

    $fixedNow = new DateTimeImmutable('2026-12-08 12:00:00', new DateTimeZone('UTC'));
    $tenDaysLater = $fixedNow->modify('+10 days')->format('Y-m-d H:i:s');

    $userId = $db->insert('users', [
        'name' => 'Billing Admin Smoke',
        'email' => 'billing-admin-' . $suffix . '@example.test',
        'password_hash' => password_hash($suffix, PASSWORD_DEFAULT),
        'role' => 'admin',
        'status' => 'active',
        'subscription_expires_at' => $tenDaysLater,
        'max_telegram_accounts' => 2,
        'max_schedule_jobs' => 10,
        'current_plan_id' => $basicPlanId,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $usersModel = new User();
    $billing = new BillingService($db);
    $user = $usersModel->find($userId);
    $assert($user !== null, 'Test user missing');

    // 1. Upgrade proration: 10 days Basic (100k/30d) -> Pro (200k/30d) = 5 days + 30 days = 35 days
    $upgradeCalc = $billing->calculatePlanApplication($user, $proPlan, $basicPlan, $fixedNow);
    $assert($upgradeCalc['mode'] === 'upgrade', 'Expected upgrade mode');
    $assert($upgradeCalc['converted_days_new'] === 5, 'Expected 5 converted days on upgrade, got ' . $upgradeCalc['converted_days_new']);
    $assert(
        $upgradeCalc['new_expires_at'] === $fixedNow->modify('+35 days')->format('Y-m-d H:i:s'),
        'Unexpected upgrade expires_at: ' . $upgradeCalc['new_expires_at']
    );

    // 2. Downgrade proration: 10 days Pro (200k/30d) -> Basic (100k/30d) = 20 days + 30 days = 50 days
    $downgradeCalc = $billing->calculatePlanApplication($user, $basicPlan, $proPlan, $fixedNow);
    $assert($downgradeCalc['mode'] === 'downgrade', 'Expected downgrade mode');
    $assert($downgradeCalc['converted_days_new'] === 20, 'Expected 20 converted days on downgrade, got ' . $downgradeCalc['converted_days_new']);
    $assert(
        $downgradeCalc['new_expires_at'] === $fixedNow->modify('+50 days')->format('Y-m-d H:i:s'),
        'Unexpected downgrade expires_at: ' . $downgradeCalc['new_expires_at']
    );

    // 3. Same plan renewal: 10 days Basic + 30 days Basic = 40 days
    $renewCalc = $billing->calculatePlanApplication($user, $basicPlan, $basicPlan, $fixedNow);
    $assert($renewCalc['mode'] === 'same_plan_renewal', 'Expected same_plan_renewal mode');
    $assert(
        $renewCalc['new_expires_at'] === $fixedNow->modify('+40 days')->format('Y-m-d H:i:s'),
        'Unexpected renewal expires_at: ' . $renewCalc['new_expires_at']
    );

    // 4. Auth verification check (both .env fallback and system_settings override)
    $webhookService = new SepayWebhookService($db);
    $badReq = new Request([], [], ['HTTP_AUTHORIZATION' => 'Apikey wrong-key'], '{}');
    $goodReq = new Request([], [], ['HTTP_AUTHORIZATION' => 'Apikey smoke-secret-' . $suffix], '{}');
    $assert(!$webhookService->verifyAuthorization($badReq), 'Expected invalid apikey to fail');
    $assert($webhookService->verifyAuthorization($goodReq), 'Expected valid apikey to pass');

    $settingsModel->saveMany(['sepay_webhook_api_key' => 'db-secret-' . $suffix]);
    $dbGoodReq = new Request([], [], ['HTTP_AUTHORIZATION' => 'Apikey db-secret-' . $suffix], '{}');
    $assert($webhookService->verifyAuthorization($dbGoodReq), 'Expected system_settings apikey to pass');
    $assert(!$webhookService->verifyAuthorization($goodReq), 'Expected system_settings apikey to override env');
    $assert($billing->isBillingReady($settingsModel->resolvedMap()), 'Expected billing ready with DB apikey');
    $settingsModel->saveMany(['sepay_webhook_api_key' => '']);

    // 5. Create order & test exact mismatch (underpaid + overpaid) does nothing
    $settingsMap = $settingsModel->resolvedMap();
    $order1 = $billing->createOrder($user, $proPlan, $settingsMap);
    $createdOrderIds[] = (int) $order1['id'];

    $underpaidId = 'SP_UNDER_' . $suffix;
    $createdSepayIds[] = $underpaidId;
    $underRes = $webhookService->handle([
        'id' => $underpaidId,
        'gateway' => 'MBBank',
        'accountNumber' => '0987654321',
        'transferType' => 'in',
        'transferAmount' => 199000,
        'content' => 'Thanh toan ' . $order1['order_code'],
    ]);
    $assert($underRes['status'] === 'amount_mismatch', 'Underpaid must be amount_mismatch');

    $overpaidId = 'SP_OVER_' . $suffix;
    $createdSepayIds[] = $overpaidId;
    $overRes = $webhookService->handle([
        'id' => $overpaidId,
        'gateway' => 'MBBank',
        'accountNumber' => '0987654321',
        'transferType' => 'in',
        'transferAmount' => 205000,
        'content' => 'Thanh toan ' . $order1['order_code'],
    ]);
    $assert($overRes['status'] === 'amount_mismatch', 'Overpaid must be amount_mismatch');

    $ordersModel = new PaymentOrder();
    $reloadedOrder1 = $ordersModel->find((int) $order1['id']);
    $reloadedUser1 = $usersModel->find($userId);
    $assert((string) $reloadedOrder1['status'] === 'pending', 'Order must remain pending after mismatch');
    $assert((string) $reloadedUser1['subscription_expires_at'] === $tenDaysLater, 'User expiry must not change on mismatch');

    $mismatchNotif = $db->fetch(
        'SELECT id FROM user_notifications WHERE user_id = :uid AND type = :type LIMIT 1',
        ['uid' => $superAdminId, 'type' => 'billing_amount_mismatch']
    );
    $assert($mismatchNotif !== null, 'Super admin must receive amount_mismatch notification');

    // 6. Late payment (expired order) with exact amount must succeed & update limits + idempotency
    $ordersModel->updateById((int) $order1['id'], [
        'status' => 'expired',
        'expires_at' => gmdate('Y-m-d H:i:s', time() - 3600),
    ]);

    $exactId = 'SP_EXACT_' . $suffix;
    $createdSepayIds[] = $exactId;
    $exactRes = $webhookService->handle([
        'id' => $exactId,
        'gateway' => 'MBBank',
        'accountNumber' => '0987654321',
        'transferType' => 'in',
        'transferAmount' => 200000,
        'content' => 'CK ' . $order1['order_code'] . ' gia han',
    ]);
    $assert($exactRes['status'] === 'matched', 'Late exact payment must match and activate');

    $paidOrder = $ordersModel->find((int) $order1['id']);
    $upgradedUser = $usersModel->find($userId);
    $assert((string) $paidOrder['status'] === 'paid', 'Order status must be paid');
    $assert((int) $upgradedUser['current_plan_id'] === $proPlanId, 'User current_plan_id must update to Pro');
    $assert((int) $upgradedUser['max_telegram_accounts'] === 10, 'User max_telegram_accounts must update to 10');
    $assert((int) $upgradedUser['max_schedule_jobs'] === 50, 'User max_schedule_jobs must update to 50');

    // Duplicate webhook with same sepay_id must be idempotent
    $dupRes = $webhookService->handle([
        'id' => $exactId,
        'gateway' => 'MBBank',
        'accountNumber' => '0987654321',
        'transferType' => 'in',
        'transferAmount' => 200000,
        'content' => 'CK ' . $order1['order_code'] . ' gia han',
    ]);
    $assert(($dupRes['duplicate'] ?? false) === true, 'Duplicate sepay_id must be ignored idempotently');
    $upgradedUserAfterDup = $usersModel->find($userId);
    $assert(
        (string) $upgradedUserAfterDup['subscription_expires_at'] === (string) $upgradedUser['subscription_expires_at'],
        'Duplicate webhook must not extend subscription twice'
    );

    $paidNotif = $db->fetch(
        'SELECT id FROM user_notifications WHERE user_id = :uid AND type = :type LIMIT 1',
        ['uid' => $userId, 'type' => 'billing_payment_paid']
    );
    $assert($paidNotif !== null, 'Admin must receive billing_payment_paid notification');

    echo "billing_sepay_smoke: OK\n";
} finally {
    if ($previousEnvKey === null) {
        unset($_ENV['SEPAY_WEBHOOK_API_KEY']);
    } else {
        $_ENV['SEPAY_WEBHOOK_API_KEY'] = $previousEnvKey;
    }

    if ($previousSettings !== []) {
        (new SystemSetting())->saveMany(array_intersect_key($previousSettings, array_flip([
            'billing_enabled',
            'sepay_bank_code',
            'sepay_account_number',
            'sepay_account_name',
            'sepay_order_prefix',
            'billing_order_ttl_minutes',
            'sepay_webhook_api_key',
        ])));
    }

    foreach ($createdSepayIds as $sepayId) {
        $db->execute('DELETE FROM sepay_transactions WHERE sepay_id = :id', ['id' => $sepayId]);
    }
    foreach ($createdOrderIds as $orderId) {
        $db->execute('DELETE FROM payment_orders WHERE id = :id', ['id' => $orderId]);
    }
    if ($userId !== null) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $userId]);
    }
    if ($superAdminId !== null) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $superAdminId]);
    }
    if ($basicPlanId !== null) {
        $db->execute('DELETE FROM subscription_plans WHERE id = :id', ['id' => $basicPlanId]);
    }
    if ($proPlanId !== null) {
        $db->execute('DELETE FROM subscription_plans WHERE id = :id', ['id' => $proPlanId]);
    }
}
