<?php

namespace App\Console\Commands;

use App\Models\Bill;
use App\Services\InvoiceProofs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrivatizeInvoiceProofs extends Command
{
    protected $signature = 'billing:privatize-proofs {--apply : Copy, verify and remove the old public copies}';

    protected $description = 'Inventory and relocate legacy invoice proofs to private storage';

    public function handle(InvoiceProofs $proofs): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $paths = [];
        $fields = ['payment_proof', ...InvoiceProofs::UTILITIES];
        Bill::query()->select(['id', ...$fields])->eachById(function (Bill $bill) use ($fields, $proofs, &$paths) {
            foreach ($fields as $field) {
                $path = $bill->{$field};
                if (is_string($path) && $proofs->isLegacyPublicPath($path)) {
                    $paths[$path] = true;
                }
            }
        });

        $pending = [];
        $problems = 0;
        foreach (array_keys($paths) as $path) {
            if ($public->exists($path)) {
                if ($private->exists($path) && $private->checksum($path) !== $public->checksum($path)) {
                    $this->error("Conflicting copies for {$path}.");
                    $problems++;
                } else {
                    $pending[] = $path;
                }
            } elseif (! $private->exists($path)) {
                $this->error("Missing referenced proof {$path}.");
                $problems++;
            }
        }

        $unreferenced = collect([...$public->allFiles('payment_proofs'), ...$public->allFiles('utility_proofs')])
            ->reject(fn (string $path) => isset($paths[$path]));
        if ($unreferenced->isNotEmpty()) {
            $this->warn("Unreferenced public proof files require manual review: {$unreferenced->count()}.");
        }

        $this->info('Referenced public copies to relocate: '.count($pending).'.');
        if ($problems || ! $this->option('apply')) {
            return $problems || $unreferenced->isNotEmpty() ? self::FAILURE : self::SUCCESS;
        }

        foreach ($pending as $path) {
            if (! $private->exists($path)) {
                $stream = $public->readStream($path);
                if (! is_resource($stream)) {
                    $this->error("Could not read {$path}.");

                    return self::FAILURE;
                }
                try {
                    $copied = $private->writeStream($path, $stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                if (! $copied) {
                    $this->error("Could not copy {$path}.");

                    return self::FAILURE;
                }
            }

            if ($private->checksum($path) !== $public->checksum($path) || ! $public->delete($path)) {
                $this->error("Could not verify and retire the public copy of {$path}.");

                return self::FAILURE;
            }
        }

        return $unreferenced->isEmpty() ? self::SUCCESS : self::FAILURE;
    }
}
