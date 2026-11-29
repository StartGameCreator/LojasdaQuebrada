<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class StoreFactory extends Factory
{
    protected $model = Store::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'user_id' => User::factory()->state(['role' => 'seller']),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'city' => 'São Paulo',
            'state' => 'SP',
            'lat' => -23.55,
            'lng' => -46.63,
            'offers_pickup' => true,
            'offers_local_delivery' => false,
            'accepts_pay_on_pickup' => true,
        ];
    }
}
