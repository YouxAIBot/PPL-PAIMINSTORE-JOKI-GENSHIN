<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'max:5120'],
            'order_no' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.max' => 'Pesan maksimal 2000 karakter',
            'attachment.image' => 'Lampiran harus berupa gambar',
            'attachment.max' => 'Ukuran gambar maksimal 5 MB',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->filled('body') && ! $this->hasFile('attachment')) {
                $validator->errors()->add('body', 'Isi pesan atau lampiran wajib diisi');
            }
        });
    }
}
