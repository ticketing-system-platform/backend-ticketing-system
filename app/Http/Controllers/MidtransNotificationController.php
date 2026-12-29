<?php

namespace App\Http\Controllers;

use App\Services\MidtransService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request, MidtransService $midtrans, OrderService $orders): JsonResponse
    {
        $payload = $request->json()->all();

        if (! $midtrans->isValidSignature($payload)) {
            return response()->json(['message' => 'Signature tidak valid.'], 403);
        }

        $notification = validator($payload, [
            'order_id' => ['required', 'string', 'max:255'],
            'gross_amount' => ['required', 'numeric'],
            'status_code' => ['required', 'digits:3'],
            'transaction_status' => ['required', 'string', 'max:50'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'payment_type' => ['nullable', 'string', 'max:100'],
            'fraud_status' => ['sometimes', 'string', 'max:50'],
            'refund_amount' => ['sometimes', 'numeric'],
            'currency' => ['sometimes', 'in:IDR'],
        ])->validate();

        $orders->handleNotification($notification);

        return response()->json(['message' => 'OK']);
    }
}
