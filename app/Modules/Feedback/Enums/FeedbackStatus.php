<?php

namespace App\Modules\Feedback\Enums;

enum FeedbackStatus: string
{
    case Received = 'received';
    case Acknowledged = 'acknowledged';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    /** transition => [allowed from, target] */
    public const TRANSITIONS = [
        'acknowledge' => [['received'], 'acknowledged'],
        'start' => [['received', 'acknowledged'], 'in_progress'],
        'resolve' => [['acknowledged', 'in_progress'], 'resolved'],
        'close' => [['resolved'], 'closed'],
        'reopen' => [['resolved', 'closed'], 'in_progress'],
    ];

    public function isOpen(): bool
    {
        return in_array($this, [self::Received, self::Acknowledged, self::InProgress], true);
    }

    public function availableTransitions(): array
    {
        return array_keys(array_filter(self::TRANSITIONS, fn ($t) => in_array($this->value, $t[0], true)));
    }

    public static function openValues(): array
    {
        return ['received', 'acknowledged', 'in_progress'];
    }
}
