<?php

namespace App\Modules\Messaging\Contracts;

interface SmsGateway
{
    /**
     * Sends one message. Returns the provider's message id.
     *
     * @throws \RuntimeException when the provider rejects the message
     */
    public function send(string $to, string $body): string;
}
