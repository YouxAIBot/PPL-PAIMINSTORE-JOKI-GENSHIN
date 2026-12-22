<?php

namespace App\Http\Requests\Order;

use App\Services\Order\ExplorePricing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExploreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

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
            'region_id' => ['required', 'integer', Rule::exists('explore_regions', 'id')->where('is_active', true)],
            'mode' => ['required', Rule::in(ExplorePricing::MODES)],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.area_id' => ['required', 'integer'],
            'items.*.progress' => ['nullable', 'required_if:mode,percent', 'integer', 'min:0', 'max:99'],
            'uid' => ['required', 'string', 'regex:/^\d{9,10}$/'],
            'server' => ['required', Rule::in(['asia', 'america', 'europe', 'twhkmo'])],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'customer_notes' => ['nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'image', 'max:5120'],
            'accept_disclaimer' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'region_id.exists' => 'Wilayah tidak tersedia',
            'items.required' => 'Pilih minimal satu daerah',
            'items.min' => 'Pilih minimal satu daerah',
            'items.*.progress.required_if' => 'Isi progres sekarang untuk Joki per Persen',
            'items.*.progress.max' => 'Progres harus di bawah 100%',
            'uid.regex' => 'UID harus 9 atau 10 digit',
            'server.in' => 'Server tidak valid',
            'username.required' => 'Email atau username akun game wajib diisi',
            'password.required' => 'Password akun game wajib diisi',
            'attachment.image' => 'Lampiran harus berupa gambar',
            'attachment.max' => 'Ukuran gambar maksimal 5 MB',
            'accept_disclaimer.accepted' => 'Setujui disclaimer terlebih dahulu',
        ];
    }
}
