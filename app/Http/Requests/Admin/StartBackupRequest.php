<?php

namespace App\Http\Requests\Admin;

use App\Enums\BackupScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartBackupRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role et le code de suppression sont assures par les middlewares de route.
        return true;
    }

    public function rules(): array
    {
        return ['scope' => ['nullable', Rule::enum(BackupScope::class)]];
    }
}
