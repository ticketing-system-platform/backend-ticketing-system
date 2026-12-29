<p style="margin:0 0 10px">
    @if ($expired)
        Pembayaran belum kami terima hingga batas waktu{{ $order->expires_at ? ' pada '.$order->expires_at->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H.i').' WIB' : '' }}.
        Pesanan Anda dibatalkan otomatis.
    @else
        Pembayaran Anda dibatalkan atau ditolak.
    @endif
    Kuota tiket sudah dikembalikan. Anda dapat memesan kembali selama tiket masih tersedia.
</p>
