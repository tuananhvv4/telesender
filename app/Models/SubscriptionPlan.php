<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class SubscriptionPlan extends Model
{
    protected string $table = 'subscription_plans';
    protected array $fillable = [
        'code',
        'name',
        'description',
        'price_vnd',
        'duration_days',
        'max_telegram_accounts',
        'max_schedule_jobs',
        'is_active',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    public function allOrdered(): array
    {
        return $this->db()->fetchAll(
            'SELECT * FROM subscription_plans ORDER BY sort_order ASC, price_vnd ASC, id ASC'
        );
    }

    public function activeOrdered(): array
    {
        return $this->db()->fetchAll(
            'SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY sort_order ASC, price_vnd ASC, id ASC'
        );
    }

    public function findByCode(string $code): ?array
    {
        return $this->db()->fetch(
            'SELECT * FROM subscription_plans WHERE code = :code LIMIT 1',
            ['code' => $code]
        );
    }
}
