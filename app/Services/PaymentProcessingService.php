<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\Log;

class PaymentProcessingService
{
    public function process(Payment $payment): void
    {
        Log::channel('stack')->info('payment.processing_started', [
            'payment_id' => $payment->id,
            'status' => $payment->status,
            'amount' => $payment->amount,
            'idempotency_key' => $payment->idempotency_key,
        ]);

        $payment->status = 'completed';

        Log::channel('stack')->info('payment.processing_completed', [
            'payment_id' => $payment->id,
            'status' => $payment->status,
            'amount' => $payment->amount,
            'idempotency_key' => $payment->idempotency_key,
        ]);
    }
}

