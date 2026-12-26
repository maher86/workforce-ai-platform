<?php

namespace App\Modules\Media;

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Internal references only. Callers must authorize the owning entity before using this service. */
final class MediaStore
{
    public const MAX_BYTES = 50 * 1024 * 1024;

    public function reference(string $key): string
    {
        $this->key($key);
        $prefix = (string) config('media.prefix');
        if (config('media.backend') === 's3' && ! preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $prefix)) {
            throw new RuntimeException('media_prefix_invalid');
        }

        return match (config('media.backend')) {
            'local' => $key,
            's3' => 's3:'.$prefix.'/'.$key,
            default => throw new RuntimeException('media_backend_invalid'),
        };
    }

    /** Copies verified bytes; never deletes the source. Record the returned reference in the DB. */
    public function publish(string $source, string $reference, ?int $expectedBytes = null, ?string $expectedSha256 = null): void
    {
        [$disk, $key] = $this->resolve($reference);
        $size = filesize($source);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new RuntimeException('media_size_invalid');
        }
        $sha256 = hash_file('sha256', $source);
        if ($sha256 === false || ($expectedBytes !== null && $expectedBytes !== $size) || ($expectedSha256 !== null && ! hash_equals($expectedSha256, $sha256))) {
            throw new RuntimeException('media_source_integrity_failed');
        }
        $stream = fopen($source, 'rb');
        if ($stream === false) {
            throw new RuntimeException('media_source_unavailable');
        }
        try {
            if ($disk instanceof AwsS3V3Adapter) {
                // BucketOwnerEnforced disables ACLs: do not send Flysystem's canned private ACL.
                $disk->getClient()->putObject([
                    'Bucket' => $disk->getConfig()['bucket'], 'Key' => $key, 'Body' => $stream,
                    'ContentLength' => $size, 'ServerSideEncryption' => 'AES256',
                    'ChecksumSHA256' => base64_encode((string) hex2bin($sha256)),
                ]);
            } elseif (! $disk->put($key, $stream, ['visibility' => 'private'])) {
                throw new RuntimeException('media_write_failed');
            }
        } finally {
            fclose($stream);
        }
        $this->verify($reference, $size, $sha256);
    }

    public function verify(string $reference, int $bytes, string $sha256): void
    {
        [$disk, $key] = $this->resolve($reference);
        $input = $disk->readStream($key);
        if (! is_resource($input)) {
            throw new RuntimeException('media_read_failed');
        }
        try {
            $hash = hash_init('sha256');
            $count = 0;
            while (! feof($input)) {
                $chunk = fread($input, 65536);
                if ($chunk === false || ($chunk === '' && ! feof($input))) {
                    throw new RuntimeException('media_read_failed');
                }
                $count += strlen($chunk);
                if ($count > self::MAX_BYTES || $count > $bytes) {
                    throw new RuntimeException('media_integrity_failed');
                }
                hash_update($hash, $chunk);
            }
            if ($count !== $bytes || ! hash_equals($sha256, hash_final($hash))) {
                throw new RuntimeException('media_integrity_failed');
            }
        } finally {
            fclose($input);
        }
    }

    /** @param string|array<array-key, string> $references */
    public function delete(string|array $references): void
    {
        foreach ((array) $references as $reference) {
            [$disk, $key] = $this->resolve($reference);
            if (! $disk->delete($key)) {
                throw new RuntimeException('media_delete_failed');
            }
        }
    }

    /** @return array{FilesystemAdapter, string} */
    public function resolve(string $reference): array
    {
        $remote = str_starts_with($reference, 's3:');
        $key = $remote ? substr($reference, 3) : $reference;
        $this->key($key);

        return [Storage::disk($remote ? 'reports_s3' : 'reports'), $key];
    }

    private function key(string $key): void
    {
        if (! preg_match('~^[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)+$~D', $key) || array_intersect(['.', '..'], explode('/', $key)) !== []) {
            throw new RuntimeException('media_reference_invalid');
        }
    }
}
