<?php

namespace App\Modules\Messaging\Jobs;

use App\Modules\Messaging\Contracts\SmsGateway;
use App\Modules\Messaging\Models\SmsMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Sends queued messages in the background (php artisan queue:work). */
class SendSmsBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public array $messageIds) {}

    public function handle(SmsGateway $gateway): void
    {
        foreach (SmsMessage::whereIn('id', $this->messageIds)->where('status', 'queued')->cursor() as $message) {
            try {
                $message->update(['status' => 'sent', 'provider_id' => $gateway->send($message->phone, $message->body), 'sent_at' => now(), 'error' => null]);
            } catch (Throwable $e) {
                $message->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
            }
        }
    }
}
