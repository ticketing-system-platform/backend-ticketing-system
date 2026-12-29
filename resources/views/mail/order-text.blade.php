TiketEvent · {{ $paid ? 'Pembayaran Berhasil' : ($expired ? 'Pesanan Kedaluwarsa' : 'Pembayaran Gagal') }}
Nomor pesanan {{ $order->order_code }}
@if ($transactionId)
ID transaksi {!! $transactionId !!}
@endif

Halo, {!! $order->user->name !!}.
@if ($paid)
Pembayaran telah kami terima. Tunjukkan satu tiket per penonton saat masuk.
@elseif ($expired)
Batas pembayaran{{ $order->expires_at ? ' pada '.$order->expires_at->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H.i').' WIB' : '' }} terlewati. Pesanan dibatalkan otomatis dan kuota tiket dikembalikan.
@else
Pembayaran dibatalkan atau ditolak. Kuota tiket telah dikembalikan.
@endif

@foreach ($shows as $show)
{!! $show['event']->title !!}
{{ $show['date'] }} · {{ $show['time'] }}
{!! $show['event']->venue !!}
@foreach ($show['items'] as $item)
{!! $item->ticketType->name !!} · {{ $item->qty }} × Rp{{ number_format($item->price, 0, ',', '.') }} = Rp{{ number_format($item->subtotal(), 0, ',', '.') }}
@if ($paid)
@foreach ($item->tickets as $ticket)
Tiket {{ $loop->iteration }} dari {{ $item->qty }} · {{ $ticket->code }}
@endforeach
@endif
@endforeach

@endforeach
{{ $paid ? 'Total dibayar' : 'Nilai pesanan' }} Rp{{ number_format($order->total, 0, ',', '.') }}
{{ $actionLabel }}
{!! $actionUrl !!}

@if ($paid)
Jaga kerahasiaan kode tiket. Kode QR juga tersedia di halaman Tiket Saya.
@endif
© 2027 TiketEvent
