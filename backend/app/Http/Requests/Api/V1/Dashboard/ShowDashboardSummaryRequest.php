<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class ShowDashboardSummaryRequest extends FormRequest
{
    private const string TIMEZONE = 'Europe/Berlin';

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
            'month' => ['sometimes', 'string', 'regex:/\A\d{4}-(0[1-9]|1[0-2])\z/'],
        ];
    }

    /**
     * First day of the requested month, or of the current month in Europe/Berlin.
     */
    public function month(): CarbonImmutable
    {
        if (! $this->has('month')) {
            return CarbonImmutable::now(self::TIMEZONE)->startOfMonth();
        }

        return new CarbonImmutable($this->string('month')->toString() . '-01', self::TIMEZONE);
    }
}
