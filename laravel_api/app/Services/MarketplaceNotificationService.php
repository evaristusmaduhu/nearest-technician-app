<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Technician;
use App\Models\User;

class MarketplaceNotificationService
{
    public function __construct(private readonly PushNotificationService $push) {}

    public function notifyUser(?User $user, string $type, string $title, string $body, array $data = []): Notification
    {
        $sent = false;
        if ($user && filled($user->device_token)) {
            $sent = $this->push->send($user->device_token, ['title' => $title, 'body' => $body], ['type' => $type, ...$data]);
        }

        return Notification::create([
            'user_id' => $user?->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'push_status' => $sent ? 'sent' : 'not_sent',
            'delivered_at' => $sent ? now() : null,
        ]);
    }

    public function notifyFundi(?Technician $fundi, string $type, string $title, string $body, array $data = []): Notification
    {
        $user = $fundi?->user;
        $token = $user?->device_token ?: $fundi?->device_token;
        $sent = false;
        if (filled($token)) {
            $sent = $this->push->send($token, ['title' => $title, 'body' => $body], ['type' => $type, ...$data]);
        }

        return Notification::create([
            'user_id' => $user?->id,
            'technician_id' => $fundi?->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'push_status' => $sent ? 'sent' : 'not_sent',
            'delivered_at' => $sent ? now() : null,
        ]);
    }
}
