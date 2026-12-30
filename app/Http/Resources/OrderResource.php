<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'total' => $this->total,
            'status' => $this->status,
            'needs_refund' => $this->whenHas('payment_received', fn () => $this->payment_received
                && in_array($this->status, ['expired', 'failed'], true)),
            // snap_token membuka halaman bayar berisi data pemesan, jadi hanya untuk pemiliknya
            // dan hanya selama order masih menunggu pembayaran
            'snap_token' => $this->when(
                $this->status === 'pending' && $this->user_id === $request->user()?->id,
                $this->snap_token,
            ),
            'expires_at' => $this->expires_at,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
            'user' => new UserResource($this->whenLoaded('user')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
