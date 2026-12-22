<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\PlatformAdmin;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request inside the signed-in portal. The route middleware has already required an active
 * platform administrator with a confirmed second factor; authorize() checks it again so a route
 * registered outside that group can never act without one.
 */
abstract class PlatformRequest extends FormRequest
{
    public function authorize(): bool
    {
        $admin = $this->user('super_admin');

        return $admin instanceof PlatformAdmin && $admin->is_active && $admin->hasConfirmedMfa();
    }

    public function admin(): PlatformAdmin
    {
        return $this->user('super_admin');
    }
}
