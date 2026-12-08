<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\SystemSetting;
use App\Services\BillingService;

class ExpiredAccessController extends Controller
{
    public function __construct(private readonly SystemSetting $settings = new SystemSetting())
    {
    }

    public function show(Request $request): void
    {
        $user = auth()->user();

        if ($user === null) {
            redirect('/login');
        }

        if (user_is_super_admin($user) || !user_is_expired($user)) {
            redirect('/');
        }

        $settingsMap = $this->settings->resolvedMap();
        $billing = new BillingService(app()->db());

        $this->render('expired', [
            'title' => 'Hết hạn sử dụng',
            'settings' => $settingsMap,
            'user' => $user,
            'canSelfRenew' => $billing->isBillingReady($settingsMap) && $billing->canUserSelfPay($user),
        ], 'guest');
    }
}
