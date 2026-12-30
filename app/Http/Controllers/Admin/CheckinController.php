<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CheckinRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;

class CheckinController extends Controller
{
    // POST /api/admin/checkin { "code": "TKT-XXXXXXXXXX", "event_id": 1 }
    public function __invoke(CheckinRequest $request)
    {
        $ticket = Ticket::with('orderItem.order.user', 'orderItem.ticketType.event')
            ->where('code', $request->code)
            ->first();

        // 1. Tiket harus ada
        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        // 2. Tiket harus untuk konser yang sedang dijaga
        $event = $ticket->orderItem->ticketType->event;

        if ($event->id !== $request->integer('event_id')) {
            return response()->json(['message' => "Tiket ini untuk konser lain: {$event->title}."], 422);
        }

        // 3. Order harus sudah dibayar dan uangnya tidak dikembalikan
        $status = $ticket->orderItem->order->status;

        if ($status !== 'paid') {
            return response()->json(['message' => $status === 'refunded'
                ? 'Tiket ini sudah direfund dan tidak berlaku.'
                : 'Order tiket ini belum lunas.'], 422);
        }

        // 4. Tiket belum pernah dipakai. Pengecekan dan penandaan dilakukan dalam satu query,
        // sehingga dua petugas yang memindai bersamaan tidak bisa sama-sama berhasil.
        // Akun demo hanya melihat hasilnya, supaya tiket yang sama bisa dicoba pengunjung lain.
        $checkedInAt = now();
        $demo = $request->user()->isDemo();
        $accepted = $demo
            ? $ticket->checked_in_at === null
            : Ticket::whereKey($ticket->id)
                ->whereNull('checked_in_at')
                ->update(['checked_in_at' => $checkedInAt]);

        if (! $accepted) {
            $ticket->refresh();

            return response()->json([
                'message' => 'Tiket sudah dipakai check-in pada '.$ticket->checked_in_at->format('d/m/Y H:i').'.',
                'data' => new TicketResource($ticket),
            ], 422);
        }

        $ticket->checked_in_at = $checkedInAt;

        return (new TicketResource($ticket))->additional([
            'message' => $demo ? 'Check-in berhasil (mode demo, tidak disimpan).' : 'Check-in berhasil.',
        ]);
    }
}
