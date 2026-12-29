<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Keeps uploaded employee and vehicle documents encrypted on disk (since
 * v3.6.1) with the site's APP_KEY. Encrypted files live under
 * encrypted-attachments/; anything else is an older, plain file and is
 * served as it is.
 */
class EncryptedAttachmentStorage
{
    private const FOLDER = 'encrypted-attachments/';

    /** Encrypts and stores an upload. Returns its path for the document's file_path. */
    public function store(UploadedFile $file, string $folder): string
    {
        $this->allowEnoughMemory();
        $path = self::FOLDER.trim($folder, '/').'/'.Str::uuid().'-'.Str::random(16).'.bin';

        // The base64 step is the format older v2 releases wrote; keep it so
        // both can be read the same way.
        $stored = Storage::put($path, Crypt::encryptString(base64_encode((string) file_get_contents($file->getRealPath()))));
        if (! $stored) {
            throw ValidationException::withMessages(['attachment' => 'The file could not be saved on the server. Please try again.']);
        }

        return $path;
    }

    /** A 10 MB file, the upload limit, needs about 95 MB: too close to a 128 MB hosting limit. */
    private function allowEnoughMemory(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < 256 * 1024 * 1024) {
            @ini_set('memory_limit', '256M');
        }
    }

    public function isEncrypted(?string $path): bool
    {
        return str_starts_with((string) $path, self::FOLDER);
    }

    /** Downloads an EmployeeDocument or VehicleDocument, decrypting it when needed. */
    public function download(object $document)
    {
        $path = (string) $document->file_path;
        abort_unless($path !== '' && Storage::exists($path), 404, 'Document file not found.');

        $filename = str_replace(['/', '\\', '%'], '-', (string) $document->original_filename) ?: 'document';
        $headers = ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];

        if (! $this->isEncrypted($path)) {
            return Storage::download($path, $filename, $headers);
        }

        $this->allowEnoughMemory();
        try {
            $plain = base64_decode(Crypt::decryptString((string) Storage::get($path)), true);
        } catch (DecryptException $e) {
            report($e);
            $plain = false;
        }
        abort_if($plain === false, 500, 'This document could not be decrypted. The APP_KEY in the settings file may have changed since it was uploaded.');

        return response()->streamDownload(function () use ($plain) {
            echo $plain;
        }, $filename, $headers + [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
            'Content-Length' => (string) strlen($plain),
        ]);
    }
}
