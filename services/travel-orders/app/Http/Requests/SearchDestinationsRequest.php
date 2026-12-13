<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Busca no Catálogo de Destinos pelo nome da cidade.
 */
class SearchDestinationsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'q' => 'texto da busca',
        ];
    }

    /**
     * Texto buscado (os espaços das pontas já saem pelo middleware global TrimStrings).
     */
    public function searchText(): string
    {
        return $this->safe()->string('q')->toString();
    }
}
