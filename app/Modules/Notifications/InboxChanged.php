<?php

namespace App\Modules\Notifications;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

class InboxChanged implements ShouldBroadcast
{
    public function __construct(private int $customerId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('customer.'.$this->customerId);
    }

    public function broadcastAs(): string
    {
        return 'inbox.changed';
    }

    /** @return array{refresh: true} */
    public function broadcastWith(): array
    {
        return ['refresh' => true];
    }
}
