<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Identity;

use App\Domain\Identity\AvatarLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Lang;

final class UploadAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `mimes` and `mimetypes` look at the file content, not at the client-supplied name or content type.
     * `dimensions` reads the image header, so it also refuses anything that is not a raster image.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $edge = AvatarLimits::MAX_SOURCE_EDGE_PIXELS;

        return [
            'avatar' => [
                'bail',
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:' . AvatarLimits::MAX_UPLOAD_KILOBYTES,
                "dimensions:max_width={$edge},max_height={$edge}",
            ],
        ];
    }

    /**
     * Own messages keep all avatar texts in the avatars lang file.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.required' => Lang::string('avatars.required'),
            'avatar.file' => Lang::string('avatars.invalid'),
            'avatar.uploaded' => Lang::string('avatars.upload_failed'),
            'avatar.mimes' => Lang::string('avatars.type'),
            'avatar.mimetypes' => Lang::string('avatars.type'),
            'avatar.max' => Lang::string('avatars.too_large', ['megabytes' => intdiv(AvatarLimits::MAX_UPLOAD_KILOBYTES, 1_024)]),
            'avatar.dimensions' => Lang::string('avatars.dimensions', ['pixels' => AvatarLimits::MAX_SOURCE_EDGE_PIXELS]),
        ];
    }

    /**
     * Raw bytes of the validated upload. Empty when there is none, which the image decoder then rejects.
     */
    public function avatarContents(): string
    {
        $file = $this->file('avatar');
        $contents = $file instanceof UploadedFile ? $file->get() : '';

        return $contents === false ? '' : $contents;
    }
}
