<?php

namespace Tests;

use App\Actions\Access\SessionAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    public function withCompletedLogin(User $user): static
    {
        return $this->actingAs($user->refresh())->withSession([SessionAccess::VERSION => $user->access_version]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
