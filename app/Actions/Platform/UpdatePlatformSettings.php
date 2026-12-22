<?php

namespace App\Actions\Platform;

use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Platform\PlatformAuditLogger;
use App\Platform\PlatformSettings;
use Illuminate\Support\Facades\DB;

/**
 * Writes platform settings and records what changed. Only keys PlatformSettings defines are written,
 * and a submission that changes nothing writes nothing and records nothing.
 */
class UpdatePlatformSettings
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $values  validated values, keyed by setting
     * @return array<int, string> the keys that changed
     */
    public function execute(PlatformAdmin $actor, array $values, ?string $reason): array
    {
        $values = array_intersect_key($values, PlatformSettings::DEFAULTS);

        return DB::transaction(function () use ($actor, $values, $reason): array {
            $stored = PlatformSetting::query()->whereIn('key', array_keys($values))->lockForUpdate()->get()->keyBy('key');
            $before = [];
            $after = [];

            foreach ($values as $key => $value) {
                $current = $stored->has($key) ? $stored[$key]->value : PlatformSettings::DEFAULTS[$key];

                if ($current === $value) {
                    continue;
                }

                $setting = $stored[$key] ?? (new PlatformSetting)->forceFill(['key' => $key]);
                $setting->forceFill(['value' => $value, 'updated_by' => $actor->getKey()])->save();
                $before[$key] = $current;
                $after[$key] = $value;
            }

            if ($after !== []) {
                $this->audit->record('settings.updated', $actor, before: $before, after: $after, metadata: array_filter(['reason' => $reason]));
            }

            return array_keys($after);
        });
    }
}
