<?php

namespace App\Media;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

/**
 * Stores uploaded images as resized WebP variants ("<base>-<variant>.webp").
 * The database keeps only the base path.
 */
class ImageStore
{
    private ImageManager $images;

    public function __construct()
    {
        $this->images = new ImageManager(Driver::class);
    }

    /** @return string the base path */
    public function store(UploadedFile $file, string $directory, string $preset): string
    {
        $source = $this->images->decodePath($file->getRealPath());
        $base = trim($directory, '/').'/'.Str::uuid()->toString();

        foreach ($this->variants($preset) as $name => [$width, $height, $fit]) {
            $image = clone $source;
            $image = $fit === 'cover' ? $image->cover($width, $height) : $image->scaleDown($width, $height);

            $this->disk()->put("{$base}-{$name}.webp", $image->encode(new WebpEncoder(quality: 82))->toString(), 'public');
        }

        return $base;
    }

    public function delete(?string $base, string $preset): void
    {
        if ($base) {
            $this->disk()->delete(array_map(fn ($name) => "{$base}-{$name}.webp", array_keys($this->variants($preset))));
        }
    }

    /** @return array<string, string>|null variant => public URL */
    public function urls(?string $base, string $preset): ?array
    {
        if (! $base) {
            return null;
        }

        $urls = [];
        foreach (array_keys($this->variants($preset)) as $name) {
            $urls[$name] = $this->disk()->url("{$base}-{$name}.webp");
        }

        return $urls;
    }

    /** @return array<string, array{int, int, string}> */
    private function variants(string $preset): array
    {
        return config("media.variants.{$preset}");
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('media.disk'));
    }
}
