<?php

use App\Billing\CollectedRevenue;
use App\Filament\Widgets\FlatRateRevenue;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

it('adds up successful euro payments, net of refunds', function () {
    $charge = fn (array $fields) => (object) [...['status' => 'succeeded', 'paid' => true, 'currency' => 'eur', 'amount_captured' => 2900, 'amount_refunded' => 0], ...$fields];

    expect(CollectedRevenue::sum([
        $charge([]),
        $charge(['amount_captured' => 29000, 'amount_refunded' => 9000]),
        $charge(['status' => 'failed', 'paid' => false]),
        $charge(['currency' => 'usd']),
    ]))->toBe(2900 + 20000);
});

it('projects the year only after its first month', function () {
    $this->travelTo(now()->setDate(2027, 1, 15));
    expect(CollectedRevenue::projection(100_000))->toBeNull();

    $this->travelTo(now()->setDate(2027, 7, 2)); // day 183 of 365
    expect(CollectedRevenue::projection(1_830_000))->toBe(3_650_000);
});

it('warns as the year nears the flat-rate limits', function (int $collected, ?int $projected, ?string $color, string $words) {
    $assessment = CollectedRevenue::assess($collected, $projected);

    expect($assessment['color'])->toBe($color)->and($assessment['message'])->toContain($words);
})->with([
    'well below' => [1_000_000, 2_000_000, null, 'Below the €85,000'],
    'on course to pass €85,000' => [5_000_000, 9_000_000, 'warning', 'At this pace'],
    'nearing €85,000' => [7_000_000, null, 'warning', 'Nearing €85,000'],
    'above €85,000' => [8_600_000, null, 'danger', 'ends next year'],
    'close to €100,000' => [9_200_000, null, 'danger', 'Close to €100,000'],
    'above €100,000' => [10_100_000, null, 'danger', 'has ended'],
]);

it('shows the year on the dashboard', function () {
    $this->mock(CollectedRevenue::class)->shouldReceive('thisYear')->andReturn(7_000_000);

    Livewire::test(FlatRateRevenue::class)
        ->assertSee('Collected in '.now()->year)->assertSee('€70,000')->assertSee('Nearing €85,000');
});

it('says so when Stripe is not set up', function () {
    config(['cashier.secret' => null]);

    Livewire::test(FlatRateRevenue::class)->assertSee('Not available');
});
