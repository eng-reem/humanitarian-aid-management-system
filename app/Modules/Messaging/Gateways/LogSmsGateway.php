<?php

namespace App\Modules\Messaging\Gateways;

use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Messaging\Contracts\SmsGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Development / demo gateway: nothing leaves the machine.
 * The log line has the phone masked and any redemption code hidden.
 */
class LogSmsGateway implements SmsGateway
{
    public function send(string $to, string $body): string
    {
        $id = 'log-'.Str::lower(Str::random(12));
        Log::info('SMS (log driver, not sent)', ['id' => $id, 'to' => HouseholdResource::mask($to), 'body' => self::hideCodes($body)]);

        return $id;
    }

    /** Redemption codes look like XXXX-XXXX. */
    public static function hideCodes(string $body): string
    {
        return preg_replace('/\b[A-Z2-9]{4}-[A-Z2-9]{4}\b/', '••••-••••', $body);
    }
}
