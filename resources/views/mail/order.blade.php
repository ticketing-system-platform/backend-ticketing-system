@php
    $images = app(\App\Mail\OrderMailImages::class);
    $qrs = $paid ? $images->ticketImages($order) : [];
    $status = $paid ? 'Pembayaran Berhasil' : ($expired ? 'Pesanan Kedaluwarsa' : 'Pembayaran Gagal');
    $rupiah = static fn ($value) => 'Rp'.number_format($value, 0, ',', '.');
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $status }} · TiketEvent</title>
    <style>
        body { margin:0; padding:0; -webkit-text-size-adjust:100%; }
        table { border-spacing:0; mso-table-lspace:0; mso-table-rspace:0; }
        img { border:0; display:block; }
        td { overflow-wrap:anywhere; }
        @media only screen and (max-width:540px) {
            .shell { padding:0 !important; }
            .inset { padding-left:20px !important; padding-right:20px !important; }
            .brand { width:137px !important; }
            .reference { font-size:11px !important; }
            .name { font-size:30px !important; line-height:36px !important; }
            .date-divider { display:none !important; }
            .time { display:block !important; }
            .pass-cell { display:block !important; width:auto !important; text-align:center !important; padding:16px 12px 0 !important; }
            .qr-cell { display:block !important; width:auto !important; border:0 !important; padding:6px 0 16px !important; }
            .qr-cell img { margin:0 auto !important; }
            .venue { font-size:14px !important; }
            .action { display:block !important; }
        }
    </style>
</head>
<body bgcolor="#070e18" style="margin:0;background:#070e18;color:#172436;font:15px/1.55 Arial,Helvetica,sans-serif">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">{{ $status }} · {{ $order->order_code }} · {{ $paid ? 'Tiket dan jadwal konser Anda tersedia.' : 'Periksa rincian dan ketersediaan tiket.' }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#070e18">
<tr><td class="shell" align="center" style="padding:28px 12px">
<!--[if mso]><table role="presentation" width="620"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#101d2c" style="max-width:620px;background:#101d2c;border-top:3px solid #ddba7b;color:#f9f5ed">
    <tr><td class="inset" style="padding:23px 32px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <tr>
                <td width="52%"><img class="brand" src="{{ $message->embed(resource_path('images/mail/tiketevent.png')) }}" width="167" alt="TiketEvent" style="width:167px;max-width:100%;height:auto;color:#efcd90;font:24px Georgia,serif"></td>
                <td class="reference" align="right" style="color:#f8f1e4;font:13px/1.6 Arial,sans-serif">
                    <span style="color:#b4bfcc;font-size:10px;letter-spacing:1.6px">NO. PESANAN</span><br>
                    {{ $order->order_code }}
                </td>
            </tr>
        </table>
    </td></tr>
    @foreach ($shows as $show)
        @php
            $event = $show['event'];
            $photo = $images->poster($event);
        @endphp
        @if ($photo)
            <tr><td><img src="{{ $message->embedData($photo, 'konser-'.$event->id.'.jpg', 'image/jpeg') }}" width="620" alt="{{ $event->title }}" style="display:block;width:100%;max-width:620px;height:auto;color:#ebcc96"></td></tr>
        @endif
        <tr><td class="inset" align="center" style="padding:26px 34px 30px;background:#101d2c;color:#faf4e9">
            <div style="font:bold 11px/1.5 Arial,sans-serif;letter-spacing:2.2px;text-transform:uppercase;color:#ebc886">{{ $status }}</div>
            <h1 class="name" style="margin:10px 0 13px;font:normal 38px/44px Georgia,'Times New Roman',serif;color:#fff8ea;overflow-wrap:anywhere">{{ $event->title }}</h1>
            <div style="color:#f1d59d;font:16px/1.65 Arial,sans-serif">{{ $show['date'] }}<span class="date-divider"> &nbsp;·&nbsp; </span><span class="time" style="white-space:nowrap">{{ $show['time'] }}</span></div>
            <div class="venue" style="color:#c3cddb;font:15px/1.6 Arial,sans-serif">{{ $event->venue }}</div>
        </td></tr>
        <tr><td class="inset" bgcolor="#fbf8f1" style="padding:26px 36px 24px;background:#fbf8f1;color:#162335;font:15px/1.6 Arial,sans-serif">
            @if ($loop->first)
                <div style="margin-bottom:6px;font:normal 23px/1.35 Georgia,serif">Halo, {{ $order->user->name }}.</div>
                @if ($paid)
                    <p style="margin:0 0 20px">Pembayaran Anda telah kami terima. Tunjukkan satu kode QR per penonton kepada petugas saat masuk.</p>
                @else
                    @include('mail.order-expired')
                @endif
            @endif
            @if ($paid)
                @include('mail.payment-success')
            @endif
            <table width="100%" cellpadding="0" cellspacing="0" aria-label="Rincian harga tiket" style="color:#192739;font:14px/1.55 Arial,sans-serif">
                @foreach ($show['items'] as $item)
                    <tr>
                        <td style="padding:12px 8px 10px 0;border-bottom:1px solid #dcd5c7">{{ $item->ticketType->name }}<br><span style="color:#536071">{{ $item->qty }} × {{ $rupiah($item->price) }}</span></td>
                        <td align="right" style="padding:12px 0 10px;border-bottom:1px solid #dcd5c7">{{ $rupiah($item->subtotal()) }}</td>
                    </tr>
                @endforeach
            </table>
        </td></tr>
    @endforeach
    <tr><td class="inset" bgcolor="#fbf8f1" style="padding:0 36px 30px;background:#fbf8f1;color:#152234">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <tr>
                <td style="color:#26374a;font:bold 14px/1.4 Arial,sans-serif">{{ $paid ? 'Total dibayar' : 'Nilai pesanan' }}</td>
                <td align="right" style="font:bold 20px/1.35 Georgia,serif;color:#101d2c">{{ $rupiah($order->total) }}</td>
            </tr>
        </table>
        @if ($transactionId)
            <p style="margin:10px 0 0;color:#576474;font:12px/1.5 Arial,sans-serif;word-break:break-all">ID transaksi &nbsp;{{ $transactionId }}</p>
        @endif
    </td></tr>
    <tr><td class="inset" align="center" style="padding:30px 36px;background:#101d2c">
        <a class="action" href="{{ $actionUrl }}" style="display:inline-block;background:#edcd94;border:1px solid #edcd94;border-radius:32px;padding:14px 34px;color:#0c1928;text-decoration:none;font:bold 15px/1.3 Arial,sans-serif">{{ $actionLabel }}</a>
        <p style="margin:18px 0 0;color:#c1cad6;font:13px/1.55 Arial,sans-serif">{{ $paid ? 'Simpan tiket ini untuk Anda sendiri. Jangan bagikan kode tiket atau QR di media sosial.' : 'Periksa ketersediaan tiket terbaru sebelum membuat pesanan baru.' }}</p>
    </td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
<p style="margin:20px 0;color:#a6b1bf;letter-spacing:1px;font:12px/1.5 Arial,sans-serif">© 2027 TiketEvent</p>
</td></tr></table>
</body>
</html>
