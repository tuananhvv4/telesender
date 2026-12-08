<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class PaymentOrder extends Model
{
    protected string $table = 'payment_orders';
    protected array $fillable = [
        'order_code',
        'user_id',
        'plan_id',
        'plan_name_snapshot',
        'amount_vnd',
        'duration_days',
        'max_telegram_accounts',
        'max_schedule_jobs',
        'status',
        'paid_amount_vnd',
        'paid_at',
        'expires_at',
        'sepay_transaction_id',
        'proration_summary',
        'created_at',
        'updated_at',
    ];

    public function findByCode(string $code): ?array
    {
        return $this->db()->fetch(
            'SELECT * FROM payment_orders WHERE order_code = :order_code LIMIT 1',
            ['order_code' => $code]
        );
    }

    public function findByCodeForUser(string $code, int $userId): ?array
    {
        return $this->db()->fetch(
            'SELECT * FROM payment_orders WHERE order_code = :order_code AND user_id = :user_id LIMIT 1',
            ['order_code' => $code, 'user_id' => $userId]
        );
    }

    public function findReusablePending(int $userId, int $planId): ?array
    {
        return $this->db()->fetch(
            'SELECT * FROM payment_orders
             WHERE user_id = :user_id
               AND plan_id = :plan_id
               AND status = :status
               AND expires_at > UTC_TIMESTAMP()
             ORDER BY id DESC
             LIMIT 1',
            [
                'user_id' => $userId,
                'plan_id' => $planId,
                'status' => 'pending',
            ]
        );
    }

    public function findLatestPendingForUser(int $userId): ?array
    {
        return $this->db()->fetch(
            'SELECT * FROM payment_orders
             WHERE user_id = :user_id
               AND status = :status
               AND expires_at > UTC_TIMESTAMP()
             ORDER BY id DESC
             LIMIT 1',
            [
                'user_id' => $userId,
                'status' => 'pending',
            ]
        );
    }

    public function paginateForUser(int $userId, int $page = 1, int $perPage = 10): array
    {
        return $this->paginateQuery(
            'SELECT COUNT(*) AS aggregate FROM payment_orders WHERE user_id = :user_id',
            'SELECT * FROM payment_orders WHERE user_id = :user_id ORDER BY id DESC',
            ['user_id' => $userId],
            $page,
            $perPage
        );
    }

    public function paginateAll(int $page = 1, int $perPage = 20, string $query = '', string $status = ''): array
    {
        $bindings = [];
        $where = ['1 = 1'];
        $query = trim($query);
        $status = trim($status);

        if ($query !== '') {
            $like = '%' . $query . '%';
            $bindings['q1'] = $like;
            $bindings['q2'] = $like;
            $bindings['q3'] = $like;
            $bindings['q4'] = $like;
            $where[] = '(po.order_code LIKE :q1 OR po.plan_name_snapshot LIKE :q2 OR u.name LIKE :q3 OR u.email LIKE :q4)';
        }

        if ($status !== '') {
            $bindings['status'] = $status;
            $where[] = 'po.status = :status';
        }

        $whereSql = implode(' AND ', $where);

        return $this->paginateQuery(
            "SELECT COUNT(*) AS aggregate
             FROM payment_orders po
             INNER JOIN users u ON u.id = po.user_id
             WHERE {$whereSql}",
            "SELECT po.*, u.name AS user_name, u.email AS user_email
             FROM payment_orders po
             INNER JOIN users u ON u.id = po.user_id
             WHERE {$whereSql}
             ORDER BY po.id DESC",
            $bindings,
            $page,
            $perPage
        );
    }

    public function expireOverduePending(): int
    {
        $stmt = $this->db()->query(
            "UPDATE payment_orders
             SET status = 'expired', updated_at = UTC_TIMESTAMP()
             WHERE status = 'pending' AND expires_at <= UTC_TIMESTAMP()"
        );

        return $stmt->rowCount();
    }
}
