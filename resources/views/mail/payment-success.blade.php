@foreach ($show['items'] as $item)
    @foreach ($item->tickets as $ticket)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="margin:0 0 13px;border:1px solid #d6c4a3;background:#fff;border-radius:12px;color:#101d2c;page-break-inside:avoid">
            <tr>
                <td class="pass-cell" style="padding:18px 22px">
                    <div style="font:bold 10px/1.5 Arial,sans-serif;letter-spacing:1.8px;color:#82632d">TIKET {{ $loop->iteration }} DARI {{ $item->qty }}</div>
                    <div style="margin:5px 0 12px;color:#101d2c;font:normal 27px/1.2 Georgia,serif">{{ $item->ticketType->name }}</div>
                    <div style="font:bold 15px/1.4 'Courier New',monospace;color:#24344a;letter-spacing:0.4px">{{ $ticket->code }}</div>
                </td>
                <td class="qr-cell" width="165" align="center" style="border-left:1px dashed #cbba99;padding:9px;width:165px">
                    @if (isset($qrs[$ticket->id]))
                        <img src="{{ $message->embedData($qrs[$ticket->id], 'tiket-'.$ticket->id.'.gif', 'image/gif') }}" width="145" height="145" alt="QR tiket {{ $loop->iteration }}" style="width:145px;height:145px;display:block;image-rendering:pixelated">
                    @else
                        <span style="font:13px/1.5 Arial,sans-serif">Buka Tiket Saya untuk melihat QR.</span>
                    @endif
                </td>
            </tr>
        </table>
    @endforeach
@endforeach
