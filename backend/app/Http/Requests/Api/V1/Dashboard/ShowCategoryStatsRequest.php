<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Validator;

final class ShowCategoryStatsRequest extends FormRequest
{
    private const string TIMEZONE = 'Europe/Berlin';

    private const int MAX_DAYS = 366;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['bail', 'required_with:to', 'string', 'date_format:Y-m-d'],
            'to' => ['bail', 'required_with:from', 'string', 'date_format:Y-m-d'],
        ];
    }

    /**
     * First day of the period, or the first day of the current month in Europe/Berlin.
     */
    public function from(): CarbonImmutable
    {
        if (! $this->has('from')) {
            return CarbonImmutable::now(self::TIMEZONE)->startOfMonth();
        }

        return new CarbonImmutable($this->string('from')->toString(), self::TIMEZONE);
    }

    /**
     * Last day of the period (inclusive), or the last day of the current month in Europe/Berlin.
     */
    public function to(): CarbonImmutable
    {
        if (! $this->has('to')) {
            return CarbonImmutable::now(self::TIMEZONE)->endOfMonth();
        }

        return new CarbonImmutable($this->string('to')->toString(), self::TIMEZONE);
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['from', 'to']) || ! $this->has('from')) {
                return;
            }

            $from = $this->from();
            $to = $this->to();

            if ($to->isBefore($from)) {
                $validator->errors()->add('to', Lang::string('dashboard.period_ends_before_start'));
            } elseif ($to->isAfter($from->addDays(self::MAX_DAYS - 1))) {
                $validator->errors()->add('to', Lang::string('dashboard.period_too_long', ['days' => self::MAX_DAYS]));
            }
        }];
    }
}
