<?php

namespace Tests\Feature\SuperAdmin\Concerns;

use App\Models\PlatformAdmin;
use PragmaRX\Google2FA\Google2FA;

/** A platform administrator signed in through the real password and second-factor flow. */
trait UsesThePortal
{
    use BrowsesLikeABrowser;

    protected PlatformAdmin $owner;

    protected function signInAsOwner(array $attributes = []): PlatformAdmin
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $this->owner = PlatformAdmin::factory()->withMfa($secret)->create(['name' => 'Ada Owner', 'email' => 'owner@getinventra.app', ...$attributes]);
        $this->signInToPlatform($this->owner, $secret);

        return $this->owner;
    }
}
