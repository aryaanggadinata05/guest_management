<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\Guest;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendWelcomeWhatsAppJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $guestId) {}

    public function handle(): void
    {
        try {
            $guest = Guest::with(['event', 'table', 'tenant', 'attendance'])->find($this->guestId);
            if (! $guest || ! $guest->event?->auto_welcome_wa || ! is_null($guest->welcome_wa_sent_at)) {
                return;
            }

            $phone = WhatsAppService::formatValidWhatsAppPhone($guest->phone);
            if (! $phone) {
                return;
            }

            $message = WhatsAppService::buildWelcomeMessage($guest);
            $result = WhatsAppService::sendRawMessage($phone, $message, 5);

            if ($result['success']) {
                $guest->update(['welcome_wa_sent_at' => now()]);

                ActivityLog::record(
                    'welcome_wa',
                    "Welcome WA terkirim otomatis ke {$guest->name} ({$phone})",
                    $guest,
                    [
                        'event_id' => $guest->event_id,
                        'phone' => $phone,
                    ]
                );
            } else {
                Log::warning('Welcome WhatsApp gagal dikirim', [
                    'guest_id' => $guest->id,
                    'phone' => $phone,
                    'reason' => $result['message'],
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Exception pada SendWelcomeWhatsAppJob', [
                'guest_id' => $this->guestId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
