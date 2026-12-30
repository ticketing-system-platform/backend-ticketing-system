<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            // Siapa pun bisa masuk memakai akun demo, jadi email pelanggan lain disamarkan
            'email' => $viewer?->isDemo() && ! $viewer->is($this->resource)
                ? Str::substr($this->email, 0, 2).'***@'.Str::afterLast($this->email, '@')
                : $this->email,
            'role' => $this->role,
            $this->mergeWhen($this->relationLoaded('favorites'), fn () => [
                'is_demo' => $this->isDemo(),
                'email_verified' => $this->hasVerifiedEmail(),
                'genres' => $this->genres ?? [],
                'favorites' => $this->favorites->modelKeys(),
                'reminders_enabled' => $this->reminders_enabled ?? true,
            ]),
        ];
    }
}
