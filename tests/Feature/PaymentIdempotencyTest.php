<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ProcessPaymentJob;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class PaymentIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_idempotency_key_creates_single_payment_and_job(): void
    {
        Bus::fake();

        $payload = [
            'amount' => 100.00,
        ];

        $headers = [
            'Idempotency-Key' => 'test-key-123',
            'Accept' => 'application/json',
        ];

        $firstResponse = $this->postJson('/api/payments', $payload, $headers);
        $firstResponse->assertAccepted();

        $secondResponse = $this->postJson('/api/payments', $payload, $headers);
        $secondResponse->assertAccepted();

        $this->assertDatabaseCount('payments', 1);

        $payment = Payment::query()->first();

        $this->assertNotNull($payment);
        $this->assertSame('test-key-123', $payment->idempotency_key);

        Bus::assertDispatchedTimes(ProcessPaymentJob::class, 1);
    }
}

