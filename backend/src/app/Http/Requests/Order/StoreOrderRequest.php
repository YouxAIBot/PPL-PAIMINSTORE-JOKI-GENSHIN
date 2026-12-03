<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aplikasi mobile mengirim game_username/game_password/notes.
     * Samakan ke nama kolom backend tanpa memaksa aplikasi berubah.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => $this->input('username', $this->input('game_username')),
            'password' => $this->input('password', $this->input('game_password')),
            'customer_notes' => $this->input('customer_notes', $this->input('notes')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'package_id' => ['required', 'integer', Rule::exists('joki_packages', 'id')->where('is_active', true)],
            'uid' => ['required', 'string', 'max:255'],
            'server' => ['required', Rule::in(['asia', 'america', 'europe', 'twhkmo'])],
            'username' => ['required_without:game_username', 'string', 'max:255'],
            'password' => ['required_without:game_password', 'string', 'max:255'],
            'game_username' => ['required_without:username', 'string', 'max:255'],
            'game_password' => ['required_without:password', 'string', 'max:255'],
            'customer_notes' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'image', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'package_id.exists' => 'Paket tidak tersedia',
            'server.in' => 'Server tidak valid',
            'attachment.image' => 'Lampiran harus berupa gambar',
            'attachment.max' => 'Ukuran gambar maksimal 5 MB',
        ];
    }
}
