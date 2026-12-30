<?php

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:cleanup')]
#[Description('Hapus pesanan percobaan lama milik akun demo dan kembalikan kuota tiketnya')]
class CleanUpDemoOrders extends Command
{
    public function handle(OrderService $orders): int
    {
        if (! config('demo.enabled')) {
            $this->info('Mode demo tidak aktif, tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $count = $orders->deleteOldDemoOrders();

        $this->info("{$count} pesanan akun demo dihapus.");

        return self::SUCCESS;
    }
}
