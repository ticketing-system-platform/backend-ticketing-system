<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    // GET /api/admin/orders?status=paid&search=budi&page=2
    // status=needs_refund: uang sudah masuk, tetapi order terlanjur ditutup
    public function index(Request $request)
    {
        $orders = Order::with('user', 'items.ticketType.event')
            ->withExists(['payments as payment_received' => fn ($query) => $query->received()])
            ->when($request->status, fn ($query, $status) => $status === 'needs_refund'
                ? $query->needsRefund()
                : $query->where('status', $status))
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(10); // response otomatis berisi data, links, dan meta

        return OrderResource::collection($orders);
    }
}
