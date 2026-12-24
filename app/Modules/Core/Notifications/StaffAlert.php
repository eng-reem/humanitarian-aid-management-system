<?php

namespace App\Modules\Core\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app alert for staff. Stores a type, parameters and a link; the text is
 * translated when shown, so each user reads it in their own language.
 * Never put personal data in the parameters.
 */
class StaffAlert extends Notification
{
    public function __construct(public string $type, public array $params = [], public ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type, 'params' => $this->params, 'url' => $this->url];
    }
}
