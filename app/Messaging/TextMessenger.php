<?php

namespace App\Messaging;

interface TextMessenger
{
    /**
     * Send a text. $template names the kind of message and $variables are
     * its values in order, for channels that only allow pre-approved wording.
     *
     * @param  list<string>  $variables
     */
    public function send(string $channel, string $to, string $body, string $template, array $variables): void;

    public function supports(string $channel): bool;
}
