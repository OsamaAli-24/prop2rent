<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceProofs
{
    public const UTILITIES = ['electricity_proof', 'water_proof', 'gas_proof', 'internet_proof'];

    public function store(UploadedFile $file, ?int $workspace): string
    {
        $directory = $workspace === null ? 'billing-proofs' : "workspaces/{$workspace}/invoice-proofs";
        $path = $file->store($directory, 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['proof' => 'The proof could not be stored.']);
        }

        return $path;
    }

    public function isLegacyPublicPath(string $path): bool
    {
        return preg_match('~\A(?:payment_proofs|utility_proofs)/[A-Za-z0-9._-]+\z~D', $path) === 1
            && ! in_array(basename($path), ['.', '..'], true);
    }

    public function disk(string $path): FilesystemAdapter
    {
        $private = Storage::disk('local');

        return $this->isLegacyPublicPath($path) && ! $private->exists($path) ? Storage::disk('public') : $private;
    }

    public function download(?string $path): StreamedResponse
    {
        abort_if($path === null, 404);
        $disk = $this->disk($path);
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
