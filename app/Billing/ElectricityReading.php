<?php

namespace App\Billing;

use Illuminate\Validation\ValidationException;

final readonly class ElectricityReading
{
    public function __construct(public ?string $opening, public ?string $closing, public ?string $rate) {}

    public static function fromDraft(array $inputs): ?self
    {
        $reading = new self(
            isset($inputs['opening']) ? (string) $inputs['opening'] : null,
            isset($inputs['closing']) ? (string) $inputs['closing'] : null,
            isset($inputs['rate']) ? (string) $inputs['rate'] : null,
        );

        return $reading->opening === null && $reading->closing === null && $reading->rate === null ? null : $reading;
    }

    public function amount(int $invoiceId, bool $allowIncomplete = false, string $input = 'electricity_readings'): ?int
    {
        $field = "{$input}.{$invoiceId}";
        $label = $input === 'solar_readings' ? 'solar' : 'electricity';
        if ($this->opening === null || $this->closing === null || $this->rate === null) {
            if ($allowIncomplete) {
                return null;
            }
            throw ValidationException::withMessages([$field => "Enter both {$label} readings and the rate."]);
        }

        $difference = $this->difference();
        if ($difference < 0) {
            throw ValidationException::withMessages([$field => "The closing {$label} reading must be at least the opening reading."]);
        }

        $amount = intdiv($difference * self::scaled($this->rate, 2) + 50000, 100000);
        if ($amount > 100000000) {
            throw ValidationException::withMessages([$field => "The calculated {$label} charge exceeds the invoice limit."]);
        }

        return $amount;
    }

    public function data(): array
    {
        return ['opening' => $this->opening, 'closing' => $this->closing, 'rate' => $this->rate];
    }

    public function consumption(): ?string
    {
        if ($this->opening === null || $this->closing === null) {
            return null;
        }

        return rtrim(rtrim(number_format($this->difference() / 1000, 3, '.', ''), '0'), '.');
    }

    private function difference(): int
    {
        return self::scaled($this->closing, 3) - self::scaled($this->opening, 3);
    }

    private static function scaled(string $value, int $places): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * (10 ** $places) + (int) str_pad($fraction, $places, '0');
    }
}
