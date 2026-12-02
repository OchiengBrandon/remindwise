<?php

declare(strict_types=1);

use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Horizon\Horizon;

it('opens Horizon to health viewers only', function (): void {
    $request = Request::create('/horizon');
    expect(Horizon::check($request))->toBeFalse();

    $this->actingAs(User::factory()->create(), 'web');
    expect(Horizon::check($request))->toBeFalse();

    $this->actingAs(PlatformUser::factory()->role(PlatformRole::Readonly)->create(), 'platform');
    expect(Horizon::check($request))->toBeTrue();

    $this->actingAs(PlatformUser::factory()->role(PlatformRole::Owner)->disabled()->create(), 'platform');
    expect(Horizon::check($request))->toBeFalse();
});
