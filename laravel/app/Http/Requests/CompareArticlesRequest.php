<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CompareArticlesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'in:urls,manual,demo'],
            'demo_id' => ['nullable', 'string', 'max:100'],
            'url_a' => ['nullable', 'url', 'max:2048'],
            'url_b' => ['nullable', 'url', 'max:2048'],
            'text_a' => ['nullable', 'string', 'max:100000'],
            'text_b' => ['nullable', 'string', 'max:100000'],
            'title_a' => ['nullable', 'string', 'max:255'],
            'title_b' => ['nullable', 'string', 'max:255'],
            'remove_stopwords' => ['sometimes', 'boolean'],
            'stemming' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $mode = $this->input('mode');

            if ($mode === 'demo' && blank($this->input('demo_id'))) {
                $validator->errors()->add('demo_id', 'A demo scenario id is required.');
            }

            if ($mode === 'urls') {
                if (blank($this->input('url_a'))) {
                    $validator->errors()->add('url_a', 'Zoomit article URL is required.');
                }
                if (blank($this->input('url_b'))) {
                    $validator->errors()->add('url_b', 'Digiato article URL is required.');
                }
            }

            if ($mode === 'manual') {
                if (blank($this->input('text_a'))) {
                    $validator->errors()->add('text_a', 'Article A text is required.');
                }
                if (blank($this->input('text_b'))) {
                    $validator->errors()->add('text_b', 'Article B text is required.');
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'remove_stopwords' => $this->boolean('remove_stopwords'),
            'stemming' => $this->boolean('stemming'),
        ]);
    }
}
