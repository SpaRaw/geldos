<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use App\Actions\Identity\UpdateSettingsAction;
use App\Domain\Identity\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * @phpstan-import-type SettingsChanges from UpdateSettingsAction
 */
final class UpdateSettingsRequest extends FormRequest
{
    private const string PAYPAL_ME_NAME_PATTERN = '/^[A-Za-z0-9]{1,20}$/D';

    /**
     * @return array<string, list<Enum|string>>
     */
    public function rules(): array
    {
        return [
            'locale' => ['sometimes', 'required', Rule::enum(Locale::class)],
            'paypal_me_name' => ['sometimes', 'nullable', 'string', 'regex:' . self::PAYPAL_ME_NAME_PATTERN],
        ];
    }

    /**
     * The validated fields the client sent. A blank `paypal_me_name` means "remove it".
     *
     * @return SettingsChanges
     */
    public function changes(): array
    {
        $input = $this->safe();
        $changes = [];

        $locale = $input->enum('locale', Locale::class);

        if ($locale instanceof Locale) {
            $changes['locale'] = $locale;
        }

        if ($input->has('paypal_me_name')) {
            $paypalMeName = $input->string('paypal_me_name')->toString();
            $changes['paypal_me_name'] = $paypalMeName === '' ? null : $paypalMeName;
        }

        return $changes;
    }
}
