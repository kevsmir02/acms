<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'password' => 'SyntheticPass!2026',
            'email_verified_at' => now(),
            'activated_at' => now(),
            'member_id' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function forMember(Member $member): static
    {
        return $this->state(fn (): array => [
            'member_id' => $member->id,
        ]);
    }

    public function unactivated(): static
    {
        return $this->state(fn (): array => [
            'activated_at' => null,
        ]);
    }
}
