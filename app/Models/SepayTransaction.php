<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class SepayTransaction extends Model
{
    protected string $table = 'sepay_transactions';
    protected array $fillable = [
        'sepay_id',
        'gateway',
        'account_number',
        'transfer_type',
        'transfer_amount',
        'content',
        'extracted_code',
        'reference_code',
        'transaction_date',
        'payment_order_id',
        'process_status',
        'process_note',
        'raw_payload_json',
        'created_at',
    ];

    public function findBySepayId(string $sepayId): ?array
    {
        return $this->db()->fetch(
            'SELECT * FROM sepay_transactions WHERE sepay_id = :sepay_id LIMIT 1',
            ['sepay_id' => $sepayId]
        );
    }

    public function paginateRecent(int $page = 1, int $perPage = 20, string $status = ''): array
    {
        $bindings = [];
        $whereSql = '1 = 1';
        $status = trim($status);

        if ($status !== '') {
            $bindings['status'] = $status;
            $whereSql = 'st.process_status = :status';
        }

        return $this->paginateQuery(
            "SELECT COUNT(*) AS aggregate
             FROM sepay_transactions st
             WHERE {$whereSql}",
            "SELECT st.*, po.order_code, u.name AS user_name, u.email AS user_email
             FROM sepay_transactions st
             LEFT JOIN payment_orders po ON po.id = st.payment_order_id
             LEFT JOIN users u ON u.id = po.user_id
             WHERE {$whereSql}
             ORDER BY st.id DESC",
            $bindings,
            $page,
            $perPage
        );
    }
}
