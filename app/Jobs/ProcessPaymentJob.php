<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Middleware\EnsurePaymentNotProcessed;
use App\Models\Payment;
use App\Services\PaymentProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessPaymentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 30;

    public int $tries = 5;

    public ?string $queue = 'payments';

    public function __construct(public readonly string $paymentId)
    {
        $this->onQueue('payments');
    }

    public function middleware(): array
    {
        return [
            new EnsurePaymentNotProcessed(),
        ];
    }

    public function backoff(): array
    {
        return [5, 10, 20, 40, 80];
    }

    public function handle(PaymentProcessingService $service): void
    {
        DB::transaction(function () use ($service): void {
            $payment = Payment::query()
                ->whereKey($this->paymentId)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                Log::channel('stack')->warning('payment.missing_in_job', [
                    'payment_id' => $this->paymentId,
                ]);

                return;
            }

            if (in_array($payment->status, ['processing', 'completed', 'failed'], true)) {
                Log::channel('stack')->info('payment.skipped_in_job', [
                    'payment_id' => $payment->id,
                    'status' => $payment->status,
                    'idempotency_key' => $payment->idempotency_key,
                ]);

                return;
            }

            $payment->status = 'processing';
            $payment->save();

            Log::channel('stack')->info('payment.lock_acquired', [
                'payment_id' => $payment->id,
                'status' => $payment->status,
                'idempotency_key' => $payment->idempotency_key,
            ]);

            try {
                $service->process($payment);
                $payment->status = 'completed';
                $payment->save();
            } catch (\Throwable $exception) {
                $payment->status = 'failed';
                $payment->save();

                Log::channel('stack')->error('payment.processing_failed', [
                    'payment_id' => $payment->id,
                    'status' => $payment->status,
                    'idempotency_key' => $payment->idempotency_key,
                    'exception_message' => $exception->getMessage(),
                    'exception_class' => $exception::class,
                ]);

                throw $exception;
            }
        });
    }

    public function failed(\Throwable $exception): void
    {
        Log::channel('stack')->critical('payment.job_failed', [
            'payment_id' => $this->paymentId,
            'exception_message' => $exception->getMessage(),
            'exception_class' => $exception::class,
        ]);
    }
}

