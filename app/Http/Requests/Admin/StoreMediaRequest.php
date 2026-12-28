<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Envoi depuis le selecteur de la mediatheque : la regle depend du type de fichier.
 */
class StoreMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role est deja assure par le middleware de route.
        return true;
    }

    public function rules(): array
    {
        $video = $this->isVideo();

        return [
            'file' => [
                'required', 'file',
                $video ? 'mimes:mp4,webm' : 'image',
                'max:'.($video ? config('media.max_video_upload_kb') : 5120),
            ],
            'apply_watermark' => 'nullable|boolean',
        ];
    }

    /**
     * Le type annonce par le navigateur ne choisit que la regle a appliquer :
     * mimes: et image controlent le contenu reel du fichier.
     */
    public function isVideo(): bool
    {
        $file = $this->file('file');

        return $file !== null && (str_starts_with((string) $file->getMimeType(), 'video/')
            || str_starts_with($file->getClientMimeType(), 'video/'));
    }
}
