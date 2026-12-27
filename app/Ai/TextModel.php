<?php

namespace App\Ai;

/**
 * A language model the garage has connected. Every assistant feature
 * talks to this, so which company's model sits behind it is a setting.
 */
interface TextModel
{
    /**
     * Send instructions and a question, and get the model's answer.
     *
     * @throws AiException when the provider cannot be reached or refuses
     */
    public function reply(string $instructions, string $question, int $maxTokens = 2000): AiReply;
}
