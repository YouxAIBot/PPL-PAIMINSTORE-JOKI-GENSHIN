<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\Storage\R2Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class ProfileController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return new UserResource($user);
    }

    public function avatar(Request $request, R2Storage $storage): UserResource
    {
        $request->validate(
            ['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            ['avatar.max' => 'Foto paling besar 2 MB', 'avatar.image' => 'File harus berupa foto', 'avatar.mimes' => 'Foto harus JPG, PNG, atau WEBP'],
        );

        $user = $request->user();
        $key = $storage->store($request->file('avatar'), 'avatars');
        // Tanpa R2 simpan path saja, sama seperti unggahan dari panel, supaya form pengguna di panel tetap mengenalinya.
        $user->update(['avatar_url' => $storage->enabled() ? $storage->url($key) : $key]);

        return new UserResource($user);
    }

    public function password(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->validated('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password lama salah'],
            ]);
        }

        $user->password = $request->validated('password');
        $user->save();

        $current = $user->currentAccessToken();
        $tokens = $user->tokens();

        if ($current instanceof PersonalAccessToken) {
            $tokens = $tokens->where('id', '!=', $current->getKey());
        }

        $tokens->delete();

        return response()->json(['message' => 'Password berhasil diubah']);
    }
}
