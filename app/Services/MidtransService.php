<?php

namespace App\Services;

use Midtrans\Config;
use Midtrans\Snap;
use Midtrans\Transaction;

class MidtransService
{
    public static function configure(): void
    {
        Config::$serverKey = (string) config('midtrans.server_key');
        Config::$isProduction = (bool) config('midtrans.is_production');
        Config::$isSanitized = (bool) config('midtrans.is_sanitized', true);
        Config::$is3ds = (bool) config('midtrans.is_3ds', true);
    }

    public static function buatSnap(string $orderId, int $grossAmount, array $customer = []): array
    {
        self::configure();

        $params = [
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => $grossAmount,
            ],
        ];

        if (!empty($customer)) {
            $params['customer_details'] = $customer;
        }

        $snap = Snap::createTransaction($params);

        return [
            'order_id'   => $orderId,
            'snap_token' => $snap->token ?? null,
            'snap_url'   => $snap->redirect_url ?? null,
        ];
    }

    public static function cekStatus(string $orderId): array
    {
        self::configure();

        $status = Transaction::status($orderId);
        $transactionStatus = $status->transaction_status ?? null;
        $fraudStatus = $status->fraud_status ?? null;

        return [
            'transaction_status' => $transactionStatus,
            'fraud_status'       => $fraudStatus,
            'gross_amount'       => $status->gross_amount ?? null,
            'paid'               => in_array($transactionStatus, ['settlement', 'capture'], true)
                && ($fraudStatus === null || $fraudStatus === 'accept'),
            'failed'             => in_array($transactionStatus, ['deny', 'cancel', 'expire'], true),
        ];
    }
}
