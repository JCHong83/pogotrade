<?php

namespace App\Media;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;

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

    /** @return list<string> validation rules for an uploaded image */
    public static function rules(): array
    {
        $max = (int) config('media.max_dimension');

        return [
            'required', 'image', 'mimes:jpg,jpeg,png,webp',
            'max:'.config('media.max_upload_kb'),
            "dimensions:max_width={$max},max_height={$max}",
        ];
    }

    /** @return string the base path */
    public function store(UploadedFile $file, string $directory, string $preset): string
    {
        $source = $this->images->decodePath($file->getRealPath());
        $base = trim($directory, '/').'/'.Str::uuid()->toString();

        foreach ($this->variants($preset) as $name => [$width, $height, $fit]) {
            $image = clone $source;
            $image = $fit === 'cover' ? $image->cover($width, $height) : $image->scaleDown($width, $height);

            // Visibility comes from the disk config: per-file ACLs are rejected by
            // S3 buckets with "bucket owner enforced" ownership (the AWS default).
            $path = "{$base}-{$name}.webp";
            if (! $this->disk()->put($path, $image->encode(new WebpEncoder(quality: 82))->toString())) {
                $this->delete($base, $preset);
                throw new RuntimeException("Could not write {$path} to the media disk.");
            }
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
