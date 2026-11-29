<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /** GET /api/profile */
    public function show(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()));
    }

    /** PUT /api/profile — ubah nama, email, nomor HP, alamat. */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $user->update($data);

        return $this->success(new UserResource($user), 'Profil berhasil diperbarui.');
    }

    /** POST /api/profile/photo — unggah foto profil (multipart, field: photo). */
    public function updatePhoto(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $user = $request->user();

        if ($user->photo) {
            Storage::disk('public')->delete($user->photo);
        }
        $user->update(['photo' => $request->file('photo')->store('profiles', 'public')]);

        return $this->success(new UserResource($user), 'Foto profil berhasil diperbarui.');
    }

    /** PUT /api/profile/password */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);
        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            return $this->error('Password lama tidak sesuai.', 422, ['current_password' => ['Password lama tidak sesuai.']]);
        }
        $user->update(['password' => $data['password']]);

        return $this->success(null, 'Password berhasil diubah.');
    }
}
