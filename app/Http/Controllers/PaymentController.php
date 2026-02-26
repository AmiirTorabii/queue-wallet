<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Jobs\ProcessPaymentJob;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function store(StorePaymentRequest $request): JsonResponse
    {
        $idempotencyKey = $request->idempotencyKey();

        if ($idempotencyKey === '') {
            return response()->json([
                'message' => 'Idempotency-Key header is required.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $existing = Payment::query()
            ->withIdempotencyKey($idempotencyKey)
            ->first();

        if ($existing) {
            Log::channel('stack')->info('payment.idempotent_request_reused', [
                'payment_id' => $existing->id,
                'status' => $existing->status,
                'idempotency_key' => $existing->idempotency_key,
            ]);

            return response()->json([
                'id' => $existing->id,
                'status' => $existing->status,
            ], Response::HTTP_ACCEPTED);
        }

        $payment = Payment::query()->create([
            'amount' => $request->input('amount'),
            'status' => 'pending',
            'idempotency_key' => $idempotencyKey,
        ]);

        Log::channel('stack')->info('payment.created', [
            'payment_id' => $payment->id,
            'status' => $payment->status,
            'amount' => $payment->amount,
            'idempotency_key' => $payment->idempotency_key,
        ]);

        Bus::dispatch(new ProcessPaymentJob($payment->id));

        return response()->json([
            'id' => $payment->id,
            'status' => $payment->status,
        ], Response::HTTP_ACCEPTED);
    }
}

