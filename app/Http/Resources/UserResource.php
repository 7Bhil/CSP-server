<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'login' => $this->login,
            'email' => $this->email,
            'must_change_password' => (bool) $this->must_change_password,
            'is_suspended' => (bool) $this->is_suspended,
            'created_at' => ApiDate::toDateTimeString($this->created_at),
            'updated_at' => ApiDate::toDateTimeString($this->updated_at),
        ];
    }
}
