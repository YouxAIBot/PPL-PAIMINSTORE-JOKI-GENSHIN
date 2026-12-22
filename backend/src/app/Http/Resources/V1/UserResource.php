<?php

namespace App\Http\Resources\V1;

use App\Services\Storage\PublicUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'role' => $this->role->value,
            'avatar_url' => PublicUrl::for($this->avatarLink(), $request),
            'show_on_leaderboard' => $this->show_on_leaderboard,
        ];
    }
}
