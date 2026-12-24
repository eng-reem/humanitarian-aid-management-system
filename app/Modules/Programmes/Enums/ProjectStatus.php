<?php

namespace App\Modules\Programmes\Enums;

enum ProjectStatus: string
{
    case Pipeline = 'pipeline';
    case Approved = 'approved';
    case Active = 'active';
    case Closing = 'closing';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    /** transition name => [allowed from-states, target state, required permission] */
    public static function transitions(): array
    {
        return [
            'approve' => [[self::Pipeline], self::Approved, 'projects.approve'],
            'activate' => [[self::Approved], self::Active, 'projects.lifecycle'],
            'start-closing' => [[self::Active], self::Closing, 'projects.lifecycle'],
            'close' => [[self::Closing], self::Closed, 'projects.lifecycle'],
            'cancel' => [[self::Pipeline, self::Approved], self::Cancelled, 'projects.approve'],
        ];
    }

    public function availableTransitions(): array
    {
        return array_keys(array_filter(self::transitions(), fn ($t) => in_array($this, $t[0], true)));
    }

    public function isEditable(): bool
    {
        return ! in_array($this, [self::Closed, self::Cancelled], true);
    }
}
