<?php

use App\Mail\OrderExpiredMail;
use App\Mail\OrderMail;
use App\Mail\OrderMailDelivery;
use App\Mail\OrderMailImages;
use App\Mail\PaymentSuccessMail;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

uses(RefreshDatabase::class);

function orderMailExample(string $status = 'paid'): Order
{
    $buyer = User::factory()->create(['name' => 'Pelanggan Uji']);
    $order = $buyer->orders()->create([
        'order_code' => 'INV-EMAIL-TEST',
        'total' => 1500000,
        'status' => $status,
        'expires_at' => now()->addMinutes(30),
    ]);
    $event = Event::create([
        'title' => 'Midnight Jazz Royale',
        'slug' => 'midnight-jazz-royale',
        'banner' => asset('images/concerts/jazz.webp'),
        'description' => 'Trio jazz',
        'start_at' => '2027-01-16 20:00:00',
        'venue' => 'Grand Ballroom Hotel Mulia, Jakarta',
        'status' => 'published',
    ]);
    $type = $event->ticketTypes()->create(['name' => 'Reguler', 'price' => 900000, 'quota' => 15]);
    $item = $order->items()->create(['ticket_type_id' => $type->id, 'price' => 750000, 'qty' => 2]);
    if ($status === 'paid') {
        $order->payments()->create(['transaction_status' => 'settlement', 'transaction_id' => 'TRX-DEMO', 'raw_response' => []]);
        $item->tickets()->createMany([['code' => 'TKT-SAMPLE0001'], ['code' => 'TKT-SAMPLE0002']]);
    }

    return $order;
}

test('SMTP waits for a free slot and delivers the waiting job only once', function () {
    config(['mail.default' => 'smtp', 'mail.order_interval_seconds' => 2]);
    $delivery = new OrderMailDelivery;
    $order = orderMailExample();
    $first = (new SendQueuedMailable(new PaymentSuccessMail($order)))->withFakeQueueInteractions();
    $second = (new SendQueuedMailable(new PaymentSuccessMail($order)))->withFakeQueueInteractions();
    $calls = 0;
    $send = function () use (&$calls): void {
        $calls++;
        // Durasi unggahan lebih lama daripada jeda antar-email.
        $this->travel(6)->seconds();
    };

    $delivery->handle($first, $send);
    $delivery->handle($second, $send);
    $second->assertReleased(2);
    expect($calls)->toBe(1);

    $this->travel(3)->seconds();
    $delivery->handle($second, $send);
    expect($calls)->toBe(2);
});

test('temporary SMTP failures are retried without logging recipient details', function (int $code, string $reason) {
    $job = (new SendQueuedMailable(new PaymentSuccessMail(orderMailExample())))->withFakeQueueInteractions();
    $send = fn () => throw new TransportException($reason.' user@example.test', $code);

    expect(fn () => (new OrderMailDelivery)->handle($job, $send))
        ->toThrow(RuntimeException::class, "Gangguan sementara SMTP ($code).");
    $job->assertNotFailed();
})->with([[451, 'Try again later'], [550, 'Too many emails per second'], [0, 'Timeout']]);

test('permanent SMTP rejections fail immediately', function () {
    $job = (new SendQueuedMailable(new OrderExpiredMail(orderMailExample('expired'))))->withFakeQueueInteractions();
    (new OrderMailDelivery)->handle($job, fn () => throw new TransportException('Mailbox unavailable', 550));

    $job->assertFailedWith(RuntimeException::class)->assertNotReleased();
});

test('a stale payment notice is skipped when its order is no longer paid', function () {
    $job = (new SendQueuedMailable(new PaymentSuccessMail(orderMailExample('failed'))))->withFakeQueueInteractions();
    (new OrderMailDelivery)->handle($job, fn () => $this->fail('Unexpected delivery'));
    $job->assertNotReleased();
});

function renderOrderMessage(OrderMail $mail): Email
{
    return Mail::mailer('array')->to('preview@example.test')->send($mail)
        ->getSymfonySentMessage()->getOriginalMessage();
}

test('order messages encrypt the queue payload and wait for commit with bounded retries', function () {
    $mail = new PaymentSuccessMail(orderMailExample()->load('user', 'items.tickets'));
    $job = new SendQueuedMailable($mail);

    expect($job->shouldBeEncrypted)->toBeTrue()
        ->and($job->afterCommit)->toBeTrue()
        ->and($job->deleteWhenMissingModels)->toBeTrue()
        ->and($job->maxExceptions)->toBe(3)
        ->and($job->timeout)->toBeLessThan(config('queue.connections.database.retry_after'))
        ->and($job->backoff())->toBe([10, 30, 90])
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThan(time() + 1700)
        ->and($mail->order->getRelations())->toBeEmpty();
});

test('paid mail embeds the correct concert and one distinct QR per issued ticket with historic prices', function () {
    $order = orderMailExample();
    $message = renderOrderMessage(new PaymentSuccessMail($order));
    $html = $message->getHtmlBody();
    $text = $message->getTextBody();
    $parts = collect($message->getAttachments());
    $images = $parts->groupBy(fn ($part) => $part->getContentType());

    expect($parts)->toHaveCount(4)
        ->and($images['image/png'])->toHaveCount(1)
        ->and($images['image/jpeg']->sole()->getBody())->toBe(
            app(OrderMailImages::class)->poster($order->items->first()->ticketType->event)
        )
        ->and($images['image/gif']->map(fn ($part) => $part->getBody())->unique())->toHaveCount(2);
    foreach ($parts as $part) {
        expect($html)->toContain('cid:'.$part->getContentId())
            ->and($part->getDisposition())->toBe('inline');
    }
    foreach ([$html, $text] as $body) {
        expect($body)->toContain('Pembayaran Berhasil', 'Pelanggan Uji', 'INV-EMAIL-TEST', 'TRX-DEMO',
            'Midnight Jazz Royale', 'Sabtu, 16 Januari 2027', '20.00 WIB', 'Grand Ballroom Hotel Mulia, Jakarta',
            'Reguler', '2 × Rp750.000', 'Rp1.500.000', 'TKT-SAMPLE0001', 'TKT-SAMPLE0002', '/my-tickets')
            ->not->toContain('Rp900.000', '/images/concerts/', '/storage/');
    }
    expect($text)->not->toContain('cid:', '<img');
});

test('unpaid notices never include a ticket, QR or payment receipt', function (string $status, string $label) {
    $order = orderMailExample();
    $order->update(['status' => $status, 'expires_at' => now()->subMinutes(6)]);
    $message = renderOrderMessage(new OrderExpiredMail($order));

    expect($message->getAttachments())->toHaveCount(2);
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain($label, 'INV-EMAIL-TEST', 'Rp1.500.000', '/#konser')
            ->not->toContain('TKT-', 'QR', 'TRX-DEMO', 'Total dibayar', '/my-tickets');
    }
})->with([['expired', 'Pesanan Kedaluwarsa'], ['failed', 'Pembayaran Gagal']]);

test('multiple concerts use separate photos, schedules and ticket classes in a single order', function () {
    $order = orderMailExample();
    $second = Event::create([
        'title' => 'Piano & Strings',
        'slug' => 'piano-strings',
        'banner' => asset('images/concerts/classical.webp'),
        'description' => 'Duet',
        'start_at' => '2027-01-17 19:30:00',
        'venue' => 'Auditorium Bandung',
        'status' => 'published',
    ]);
    $type = $second->ticketTypes()->create(['name' => 'Royal', 'price' => 2000000, 'quota' => 8]);
    $item = $order->items()->create(['ticket_type_id' => $type->id, 'price' => 2000000, 'qty' => 1]);
    $item->tickets()->create(['code' => 'TKT-SAMPLE0003']);
    $order->update(['total' => 3500000]);
    $message = renderOrderMessage(new PaymentSuccessMail($order));
    $images = collect($message->getAttachments())->groupBy(fn ($part) => $part->getContentType());

    expect($images['image/jpeg']->map(fn ($part) => $part->getBody())->unique())->toHaveCount(2)
        ->and($images['image/gif'])->toHaveCount(3)
        ->and($message->getHtmlBody())->toContain('Piano &amp; Strings')
        ->and($message->getTextBody())->toContain('Piano & Strings');
    foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
        expect($body)->toContain('Midnight Jazz Royale', 'Royal', '19.30 WIB', 'TKT-SAMPLE0003', 'Rp3.500.000');
    }
});

test('a missing local photo and unavailable QR renderer preserve codes and the account link', function () {
    Process::fake(['*' => Process::result(exitCode: 1)]);
    $order = orderMailExample();
    $order->items->first()->ticketType->event->update(['banner' => 'https://example.test/unavailable.jpg']);
    $message = renderOrderMessage(new PaymentSuccessMail($order));

    expect($message->getAttachments())->toHaveCount(1)
        ->and($message->getHtmlBody())->toContain('Buka Tiket Saya', 'TKT-SAMPLE0001', 'TKT-SAMPLE0002', '/my-tickets')
        ->not->toContain('https://example.test/unavailable.jpg');
});

test('an order cannot be sent to a transport that records ticket credentials', function (string $mailer) {
    config(['mail.default' => $mailer]);
    $job = (new SendQueuedMailable(new PaymentSuccessMail(orderMailExample())))->withFakeQueueInteractions();
    (new OrderMailDelivery)->handle($job, fn () => $this->fail('Ticket contents reached a log'));

    $job->assertFailedWith(RuntimeException::class);
})->with(['log', 'failover']);

test('the database worker retries a temporary refusal and delivers exactly one message', function () {
    config(['queue.default' => 'database', 'queue.connections.database.queue' => 'mail-test', 'mail.default' => 'array']);
    $attempt = 0;
    app('events')->listen(MessageSending::class, function () use (&$attempt) {
        if (++$attempt === 1) {
            throw new TransportException('Too many emails per second', 550);
        }
    });
    $order = orderMailExample();
    Mail::to('preview@example.test')->queue(new PaymentSuccessMail($order));
    $messages = Mail::mailer('array')->getSymfonyTransport();
    $work = fn () => app('queue.worker')->runNextJob('database', 'mail-test', new WorkerOptions(sleep: 0, maxTries: 3));

    expect(DB::table('jobs')->sole()->payload)->not->toContain('preview@example.test', 'TKT-SAMPLE', $order->order_code);
    $work();
    expect($attempt)->toBe(1)
        ->and($messages->messages())->toBeEmpty()
        ->and(DB::table('jobs')->sole()->attempts)->toBe(1);

    $this->travel(11)->seconds();
    $work();
    $work();
    expect($attempt)->toBe(2)
        ->and($messages->messages())->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($order->tickets()->count())->toBe(2);
});
