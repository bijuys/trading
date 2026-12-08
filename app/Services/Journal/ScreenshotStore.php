<?php

namespace App\Services\Journal;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trade screenshots live in a PRIVATE Amazon S3 bucket (or local private storage as a fallback).
 * They are never public: the app checks ownership and then hands out a 5-minute signed URL.
 */
class ScreenshotStore
{
    public static function diskName(): string
    {
        $wanted = config('tradingwise.journal.disk', 's3');

        return $wanted === 's3' && self::s3Ready() ? 's3' : 'local';
    }

    public static function s3Ready(): bool
    {
        return class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class)
            && config('filesystems.disks.s3.bucket') && config('filesystems.disks.s3.key') && config('filesystems.disks.s3.region');
    }

    public static function status(): array
    {
        $wanted = config('tradingwise.journal.disk', 's3');
        $problems = [];
        if ($wanted === 's3') {
            if (! class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class)) {
                $problems[] = 'Composer package missing — run: composer require league/flysystem-aws-s3-v3 "^3.0" -W';
            }
            foreach (['key' => 'AWS_ACCESS_KEY_ID', 'secret' => 'AWS_SECRET_ACCESS_KEY', 'region' => 'AWS_DEFAULT_REGION', 'bucket' => 'AWS_BUCKET'] as $k => $env) {
                if (! config("filesystems.disks.s3.$k")) {
                    $problems[] = "$env is empty in .env";
                }
            }
        }

        return ['wanted' => $wanted, 'using' => self::diskName(), 'problems' => $problems];
    }

    private static function disk(string $name): Filesystem
    {
        return Storage::disk($name);
    }

    /** @return array{disk:string,path:string,name:string,size:int} */
    public static function store(UploadedFile $file, int $userId): array
    {
        $disk = self::diskName();
        $ext = strtolower($file->extension() ?: 'png');
        $path = 'journal/'.$userId.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$ext;

        self::disk($disk)->putFileAs(dirname($path), $file, basename($path), $disk === 's3' ? ['visibility' => 'private', 'ContentType' => $file->getMimeType()] : []);

        return ['disk' => $disk, 'path' => $path, 'name' => mb_substr($file->getClientOriginalName() ?: 'screenshot.'.$ext, 0, 120), 'size' => $file->getSize()];
    }

    public static function delete(array $shot): void
    {
        try {
            self::disk($shot['disk'] ?? 'local')->delete($shot['path']);
        } catch (\Throwable $e) {
            Log::warning('Could not delete screenshot '.$shot['path'].': '.$e->getMessage());
        }
    }

    /** Redirect to a short-lived signed S3 URL, or stream the local file. */
    public static function respond(array $shot): Response
    {
        $disk = $shot['disk'] ?? 'local';
        if ($disk === 's3') {
            return redirect()->away(Storage::disk('s3')->temporaryUrl($shot['path'], now()->addMinutes(5)));
        }
        abort_unless(Storage::disk($disk)->exists($shot['path']), 404);

        return response()->file(Storage::disk($disk)->path($shot['path']), [
            'Cache-Control' => 'private, max-age=300',
            'Content-Disposition' => 'inline',
        ]);
    }
}
