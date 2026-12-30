<?php

namespace App\Console\Commands;

use App\Services\SampleOrderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:orders {--remove : Hapus semua pesanan contoh beserta pelanggannya}')]
#[Description('Buat ulang pesanan contoh untuk dashboard situs demo')]
class FillSampleOrders extends Command
{
    public function handle(SampleOrderService $samples): int
    {
        if ($this->option('remove')) {
            $this->info("{$samples->remove()} pesanan contoh dihapus.");

            return self::SUCCESS;
        }

        if (! config('demo.enabled')) {
            $this->info('Mode demo tidak aktif, tidak ada yang dibuat.');

            return self::SUCCESS;
        }

        $this->info("{$samples->rebuild()} pesanan contoh dibuat.");

        return self::SUCCESS;
    }
}
