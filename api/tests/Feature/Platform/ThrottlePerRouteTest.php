<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Story run (29 Dec 2026): one action's limit is not used up by the person's other actions. */
final class ThrottlePerRouteTest extends TestCase
{
    public function test_each_route_counts_its_own_requests(): void
    {
        Cache::flush();
        Route::middleware('throttle:2,1')->get('/_throttle/a', fn () => 'a');
        Route::middleware('throttle:2,1')->get('/_throttle/b', fn () => 'b');

        $this->get('/_throttle/a')->assertOk();
        $this->get('/_throttle/a')->assertOk();
        $this->get('/_throttle/b')->assertOk(); // before: 429, the shared counter was already at 2
        $this->get('/_throttle/b')->assertOk();
        $this->get('/_throttle/a')->assertStatus(429); // each limit still holds
        $this->get('/_throttle/b')->assertStatus(429);
    }
}
