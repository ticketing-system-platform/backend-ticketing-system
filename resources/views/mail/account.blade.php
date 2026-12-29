<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $title }} · TiketEvent</title>
    <style>
        body { margin:0; padding:0; -webkit-text-size-adjust:100%; }
        table { border-spacing:0; mso-table-lspace:0; mso-table-rspace:0; }
        img { border:0; display:block; }
        td { overflow-wrap:anywhere; }
        @media only screen and (max-width:540px) {
            .shell { padding:0 !important; }
            .inset { padding-left:20px !important; padding-right:20px !important; }
            .name { font-size:30px !important; line-height:36px !important; }
            .action { display:block !important; }
        }
    </style>
</head>
<body bgcolor="#070e18" style="margin:0;background:#070e18;color:#172436;font:15px/1.55 Arial,Helvetica,sans-serif">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">{{ $intro }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#070e18">
<tr><td class="shell" align="center" style="padding:28px 12px">
<!--[if mso]><table role="presentation" width="620"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#101d2c" style="max-width:620px;background:#101d2c;border-top:3px solid #ddba7b;color:#f9f5ed">
    <tr><td class="inset" style="padding:23px 32px">
        <img src="{{ $message->embed(resource_path('images/mail/tiketevent.png')) }}" width="167" alt="TiketEvent" style="width:167px;max-width:100%;height:auto;color:#efcd90;font:24px Georgia,serif">
    </td></tr>
    <tr><td class="inset" align="center" style="padding:14px 34px 32px;background:#101d2c;color:#faf4e9">
        <h1 class="name" style="margin:0;font:normal 38px/44px Georgia,'Times New Roman',serif;color:#fff8ea">{{ $title }}</h1>
    </td></tr>
    <tr><td class="inset" align="center" bgcolor="#fbf8f1" style="padding:30px 36px;background:#fbf8f1;color:#162335;font:15px/1.6 Arial,sans-serif">
        <p style="margin:0 0 24px">{{ $intro }}</p>
        <a class="action" href="{{ $actionUrl }}" style="display:inline-block;background:#101d2c;border:1px solid #101d2c;border-radius:32px;padding:14px 34px;color:#fff8ea;text-decoration:none;font:bold 15px/1.3 Arial,sans-serif">{{ $actionLabel }}</a>
        <p style="margin:24px 0 0;color:#536071;font:13px/1.6 Arial,sans-serif">{{ $note }}</p>
    </td></tr>
    <tr><td class="inset" style="padding:22px 36px;background:#101d2c;color:#c1cad6;font:12px/1.6 Arial,sans-serif">
        Tombol tidak bisa dibuka? Salin alamat ini ke browser:<br>
        <a href="{{ $actionUrl }}" style="color:#edcd94;word-break:break-all">{{ $actionUrl }}</a>
    </td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
<p style="margin:20px 0;color:#a6b1bf;letter-spacing:1px;font:12px/1.5 Arial,sans-serif">© 2027 TiketEvent</p>
</td></tr></table>
</body>
</html>
