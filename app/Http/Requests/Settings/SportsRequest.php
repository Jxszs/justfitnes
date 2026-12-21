<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class SportsRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'user_id' => 'prohibited',
            'display_name' => 'present|nullable|string|max:100',
            'birth_year' => 'present|nullable|integer|min:1900|max:'.now()->year,
            'sex' => 'present|nullable|in:male,female,other',
            'height_cm' => 'present|nullable|numeric|gt:0|max:999.99|decimal:0,2',
            'bio' => 'present|nullable|string|max:500',
            'timezone' => 'required|string|timezone:all|max:64',
            'week_starts_on' => 'required|integer|between:1,7',
            'preferred_weight_unit' => 'required|in:kg,lb',
            'preferred_distance_unit' => 'required|in:km,mi',
            'preferred_body_weight_unit' => 'required|in:kg,lb',
            'show_seconds' => 'required|boolean',
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'birth_year.*' => 'Ingresa un año entre 1900 y '.now()->year.'.',
            'height_cm.*' => 'Ingresa una altura positiva de hasta 999,99 cm con dos decimales como máximo.',
            'display_name.*' => 'Usa hasta 100 caracteres.',
            'bio.*' => 'Usa hasta 500 caracteres.',
            'timezone.*' => 'Elige una zona horaria válida.',
            '*.in' => 'Selecciona una opción válida.',
            'week_starts_on.*' => 'Elige un día de la semana.',
            'show_seconds.*' => 'Elige si deseas mostrar los segundos.',
        ];
    }
}
