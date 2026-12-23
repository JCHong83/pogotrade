<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->user = User::factory()->create();
    $this->company = Company::factory()->ownedBy($this->user)->create();
    $this->actingAs($this->user);
});

it('stores the logo as resized WebP variants and replaces the old one', function () {
    $url = "/api/v1/manage/companies/{$this->company->id}/logo";

    $this->postJson($url, ['logo' => UploadedFile::fake()->image('logo.png', 900, 600)])
        ->assertOk()
        ->assertJsonStructure(['data' => ['logo' => ['sm', 'lg']]]);

    $first = $this->company->refresh()->logo_path;
    Storage::disk('public')->assertExists(["{$first}-sm.webp", "{$first}-lg.webp"]);
    [$width, $height] = getimagesizefromstring(Storage::disk('public')->get("{$first}-lg.webp"));
    expect([$width, $height])->toBe([512, 512]);

    $this->postJson($url, ['logo' => UploadedFile::fake()->image('new.jpg', 300, 300)])->assertOk();
    Storage::disk('public')->assertMissing("{$first}-sm.webp");
});

it('rejects files that are not images', function () {
    $this->postJson("/api/v1/manage/companies/{$this->company->id}/logo", [
        'logo' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
    ])->assertJsonValidationErrors('logo');
});

it('rejects images with too many pixels', function () {
    $this->postJson("/api/v1/manage/companies/{$this->company->id}/logo", [
        'logo' => UploadedFile::fake()->image('huge.png', 6001, 100),
    ])->assertJsonValidationErrors('logo');
});

it('adds and removes product images, up to the limit', function () {
    $product = Product::factory()->for($this->company)->create();
    $url = "/api/v1/manage/products/{$product->id}/images";

    foreach (range(1, 8) as $i) {
        $this->postJson($url, ['image' => UploadedFile::fake()->image("p{$i}.jpg", 2000, 1500)])->assertOk();
    }
    $this->postJson($url, ['image' => UploadedFile::fake()->image('p9.jpg')])->assertJsonValidationErrors('image');

    $image = $product->images()->first();
    [$width] = getimagesizefromstring(Storage::disk('public')->get("{$image->path}-large.webp"));
    expect($width)->toBe(1600);

    $this->deleteJson("/api/v1/manage/product-images/{$image->id}")->assertOk()->assertJsonCount(7, 'data.images');
    Storage::disk('public')->assertMissing("{$image->path}-thumb.webp");
});

it('does not let others upload', function () {
    $this->actingAs(User::factory()->create())
        ->postJson("/api/v1/manage/companies/{$this->company->id}/logo", ['logo' => UploadedFile::fake()->image('x.png')])
        ->assertForbidden();
});
