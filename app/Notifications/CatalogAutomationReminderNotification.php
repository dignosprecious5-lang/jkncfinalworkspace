<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CatalogAutomationReminderNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $message,
        public ?string $url = null,
        public string $module = 'Services',
        public string $channel = 'email_and_app',
        public ?string $actionText = 'View in ORDO',
        public ?string $footerNote = null,
        public string $icon = 'fa-bell'
    ) {}

    public function via(object $notifiable): array
    {
        $normalized = strtolower(trim($this->channel));

        // External client recipients (Notification::route('mail', ...)) only receive email
        if ($notifiable instanceof AnonymousNotifiable) {
            return in_array($normalized, ['email_only', 'email_and_app'], true) ? ['mail'] : [];
        }

        $channels = [];

        if (in_array($normalized, ['app_only', 'email_and_app'], true)) {
            $channels[] = 'database';
            $channels[] = 'broadcast';
        }

        if (in_array($normalized, ['email_only', 'email_and_app'], true)) {
            $email = $notifiable->email ?? null;
            if (is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
                $channels[] = 'mail';
            }
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $greetingName = is_object($notifiable) && isset($notifiable->name) && is_string($notifiable->name) && trim($notifiable->name) !== ''
            ? 'Hello ' . trim($notifiable->name) . ','
            : 'Hello,';

        $mail = (new MailMessage())
            ->subject('[ORDO] ' . $this->title)
            ->greeting($greetingName)
            ->line($this->message);

        if ($this->url && ! ($notifiable instanceof AnonymousNotifiable)) {
            $actionUrl = str_starts_with($this->url, 'http')
                ? $this->url
                : url($this->url);
            $mail->action($this->actionText ?: 'Open in ORDO', $actionUrl);
        }

        if ($this->footerNote) {
            $mail->line($this->footerNote);
        }

        return $mail->salutation('Regards, John Kelly & Company (ORDO)');
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'module' => $this->module,
            'icon' => $this->icon,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage([
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'module' => $this->module,
            'icon' => $this->icon,
            'created_at' => now()->diffForHumans(),
        ]);
    }

    public function broadcastType(): string
    {
        return 'system.notification';
    }
}
