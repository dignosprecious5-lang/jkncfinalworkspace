<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TargetedWorkflowNotification extends Notification
{
    use Queueable;

    public array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    public function toArray(mixed $notifiable): array
    {
        return [
            'title' => $this->data['title'] ?? 'New Assignment',
            'message' => $this->data['message'] ?? 'You have been assigned a workflow task.',
            'body' => $this->data['message'] ?? 'You have been assigned a workflow task.',
            'url' => $this->data['url'] ?? '#',
            'action_url' => $this->data['url'] ?? '#',
            'module' => $this->data['module'] ?? 'Workflow',
            'icon' => $this->data['icon'] ?? 'fa-user-check',
            'button_label' => $this->data['button_label'] ?? 'Open',
            'assigned_by' => $this->data['assigned_by'] ?? null,
            'created_at' => now()->toIso8601String(),
        ];
    }
}
