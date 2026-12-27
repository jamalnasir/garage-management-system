<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One request to the AI provider, kept so the owner can see how much
 * the assistant is used. Tokens are what providers charge by.
 */
#[Fillable(['user_id', 'feature', 'provider', 'model', 'input_tokens', 'output_tokens'])]
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ai_usage';
}
