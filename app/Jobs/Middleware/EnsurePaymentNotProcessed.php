<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use App\Models\Payment;
use Closure;
use Illuminate\Support\Facades\Log;

class EnsurePaymentNotProcessed
{
    public function handle(object $job, Closure $next): void
    {
        $payment = $this->resolvePayment($job);

        if (! $payment) {
            Log::channel('stack')->warning('payment.missing_in_middleware', [
                'job' => get_class($job),
            ]);

            return;
        }

        if (in_array($payment->status, ['processing', 'completed', 'failed'], true)) {
            Log::channel('stack')->info('payment.skipped_by_middleware', [
                'payment_id' => $payment->id,
                'status' => $payment->status,
                'idempotency_key' => $payment->idempotency_key,
            ]);

            return;
        }

        $next($job);
    }

    private function resolvePayment(object $job): ?Payment
    {
        if (property_exists($job, 'paymentId')) {
            return Payment::query()->find($job->paymentId);
        }

        if (method_exists($job, 'payment')) {
            $payment = $job->payment();

            if ($payment instanceof Payment) {
                return $payment;
            }
        }

        return null;
    }
}

