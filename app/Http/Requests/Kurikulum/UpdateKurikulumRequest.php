<?php

namespace App\Http\Requests\Kurikulum;

use App\Enums\StatusKurikulum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKurikulumRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id_prodi' => ['required', 'exists:prodi,id'],
            'nama_kurikulum' => ['required', 'string'],
            'tahun_mulai' => ['nullable', 'integer'],
            'berlaku_sampai' => ['required', 'integer'],
            'status' => ['nullable', Rule::enum(StatusKurikulum::class)],
            'dokumen_url' => ['nullable', 'string', 'url'],
            'profil_lulusan' => ['nullable', 'string'],
            'sk_kurikulum' => ['nullable', 'string'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_prodi.required' => 'Program studi wajib dipilih.',
            'id_prodi.exists' => 'Program studi tidak ditemukan.',
            'nama_kurikulum.required' => 'Nama kurikulum wajib diisi.',
            'berlaku_sampai.required' => 'Tahun masa berakhir kurikulum wajib diisi.',
            'status.Illuminate\Validation\Rules\Enum' => 'Status kurikulum harus berupa Aktif atau Arsip.',
            'dokumen_url.url' => 'Format URL dokumen kurikulum tidak valid.',
        ];
    }
}
