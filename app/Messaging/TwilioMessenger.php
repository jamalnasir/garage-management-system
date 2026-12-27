<?php

namespace App\Messaging;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends SMS and WhatsApp messages through Twilio.
 *
 * SMS takes any wording. WhatsApp only lets a business start a
 * conversation with a template the garage has had approved, so each kind
 * of message needs its template id in config/services.php.
 */
class TwilioMessenger implements TextMessenger
{
    public function supports(string $channel): bool
    {
        $twilio = config('services.twilio');

        if (blank($twilio['sid']) || blank($twilio['token'])) {
            return false;
        }

        return match ($channel) {
            'sms' => filled($twilio['from']),
            'whatsapp' => filled($twilio['whatsapp_from']),
            default => false,
        };
    }

    public function send(string $channel, string $to, string $body, string $template, array $variables): void
    {
        $twilio = config('services.twilio');

        $message = $channel === 'whatsapp'
            ? $this->whatsapp($to, $template, $variables)
            : ['From' => $twilio['from'], 'To' => $to, 'Body' => $body];

        $response = Http::withBasicAuth($twilio['sid'], $twilio['token'])
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$twilio['sid']}/Messages.json", $message);

        if ($response->failed()) {
            throw new RuntimeException('Twilio did not accept the message: '.$response->json('message', 'no reason given'));
        }
    }

    /**
     * @param  list<string>  $variables
     * @return array<string, string>
     */
    private function whatsapp(string $to, string $template, array $variables): array
    {
        $contentSid = config("services.twilio.whatsapp_templates.{$template}");

        if (blank($contentSid)) {
            throw new RuntimeException("No WhatsApp template is configured for the \"{$template}\" message.");
        }

        return [
            'From' => 'whatsapp:'.config('services.twilio.whatsapp_from'),
            'To' => 'whatsapp:'.$to,
            'ContentSid' => $contentSid,
            'ContentVariables' => json_encode(
                collect($variables)->mapWithKeys(fn (string $value, int $i) => [(string) ($i + 1) => $value])->all(),
            ),
        ];
    }
}
