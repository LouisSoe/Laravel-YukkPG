<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Services\Payment\DTOs\PaymentRequestDTO;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        $channels = PaymentRequestDTO::SUPPORTED_CHANNELS;

        return [
            'id'             => Str::uuid(),
            'order_id'       => 'ORDER-' . strtoupper(Str::random(8)),
            'amount'         => fake()->numberBetween(10000, 5000000),
            'channel'        => fake()->randomElement($channels),
            'status'         => fake()->randomElement(['pending', 'success', 'failed', 'expired']),
            'customer_name'  => fake()->name(),
            'customer_phone' => '081' . fake()->numerify('#########'),
            'customer_email' => fake()->safeEmail(),
            'description'    => fake()->sentence(),
            'session_id'     => Str::random(20),
            'payment_url'    => fake()->url(),
            'va_number'      => null,
            'expired_at'     => now()->addHours(24),
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => 'pending']);
    }

    public function success(): static
    {
        return $this->state(['status' => 'success']);
    }

    public function failed(): static
    {
        return $this->state(['status' => 'failed']);
    }

    public function qris(): static
    {
        return $this->state(['channel' => PaymentRequestDTO::CHANNEL_QRIS]);
    }

    public function virtualAccount(string $bank = 'BCA'): static
    {
        return $this->state([
            'channel'   => PaymentRequestDTO::CHANNEL_VA,
            'va_number' => '880' . fake()->numerify('##############'),
        ]);
    }
}
