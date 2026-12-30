<?php

declare(strict_types=1);

namespace App\Messaging;

use App\Billing\UsageMeter;
use App\Identity\Messaging\SmsChannel;
use App\Testing\TestOutbox;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Short text messages to a phone: WhatsApp (approved template with one text part) first, then SMS, else the log.
 * Used for learner reminders (Sprint 4) and mentor links (Sprint 5.3).
 */
final class TextMessages
{
    public function __construct(private readonly SmsChannel $sms, private readonly UsageMeter $meter) {}

    /** @return string the channel used: whatsapp · sms · log */
    public function send(string $phone, string $text, string $locale): string
    {
        $override = config('identity.messaging.driver_override');
        $wa = (array) config('identity.messaging.whatsapp');
        if ($override !== 'log' && filled($wa['token'] ?? null) && filled($wa['phone_number_id'] ?? null) && filled($wa['reminder_template'] ?? null) && $this->meter->allowsReminder('whatsapp')) {
            $response = Http::withToken((string) $wa['token'])->timeout(8)->post(sprintf('https://graph.facebook.com/%s/%s/messages', $wa['api_version'], $wa['phone_number_id']), [
                'messaging_product' => 'whatsapp', 'to' => ltrim($phone, '+'), 'type' => 'template',
                'template' => ['name' => $wa['reminder_template'], 'language' => ['code' => $locale], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $text]]]]],
            ]);
            if ($response->successful()) {
                $this->meter->record('whatsapp', 'reminder');

                return 'whatsapp';
            }
            Log::warning('WhatsApp message failed: HTTP '.$response->status());
        }
        if ($override !== 'log' && $this->sms->isConfigured() && $this->meter->allowsReminder('sms')) {
            $this->sms->sendText($phone, $text);
            $this->meter->record('sms', 'reminder');

            return 'sms';
        }
        Log::info('Text message (log channel)', ['to' => substr($phone, 0, 5).'…', 'text' => $text]);
        TestOutbox::record('sms', $phone, null, $text); // test servers only

        return 'log';
    }
}
