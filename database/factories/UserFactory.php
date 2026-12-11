<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '010' . fake()->unique()->numerify('########'),
            'password' => Hash::make('password-for-tests'),
            'remember_token' => Str::random(10),
            'address' => 'Test address',
            'is_admin' => false,
        ];
    }
}
