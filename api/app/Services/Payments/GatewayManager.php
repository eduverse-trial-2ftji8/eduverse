<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;

class GatewayManager
{
    protected array $resolved = [];

    public function driver(?string $name = null): PaymentGateway
    {
        $name = $name ?: (string) config('eduverse.payments.default');

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        $class = config('eduverse.payments.providers.'.$name.'.class');

        if (! $class || ! class_exists($class)) {
            throw new GatewayNotConfiguredException('Unknown payment provider: '.$name);
        }

        return $this->resolved[$name] = app($class);
    }

    public function available(): array
    {
        return array_keys(config('eduverse.payments.providers', []));
    }
}
