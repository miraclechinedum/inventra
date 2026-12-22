<?php

namespace App\Http\Requests\SuperAdmin;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** The reporting window for platform analytics: business-timezone dates, at most a year and a day. */
class AnalyticsRequest extends PlatformRequest
{
    public const MAX_DAYS = 366;

    public const DEFAULT_DAYS = 30;

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'to' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->fromDate()->greaterThan($this->toDate())) {
                    $validator->errors()->add('from', 'The start date must be on or before the end date.');
                } elseif ($this->fromDate()->diffInDays($this->toDate()) + 1 > self::MAX_DAYS) {
                    $validator->errors()->add('to', 'Choose a range of '.self::MAX_DAYS.' days or fewer.');
                }
            },
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('super-admin.analytics');
    }

    public function fromDate(): CarbonImmutable
    {
        $from = $this->input('from');

        return is_string($from) && $from !== ''
            ? CarbonImmutable::createFromFormat('!Y-m-d', $from, config('business.timezone'))
            : $this->toDate()->subDays(self::DEFAULT_DAYS - 1);
    }

    public function toDate(): CarbonImmutable
    {
        $to = $this->input('to');

        return is_string($to) && $to !== ''
            ? CarbonImmutable::createFromFormat('!Y-m-d', $to, config('business.timezone'))
            : CarbonImmutable::now(config('business.timezone'))->startOfDay();
    }
}
