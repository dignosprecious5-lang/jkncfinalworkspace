<?php

namespace App\Console\Commands;

use App\Models\Deal;
use App\Models\OperationalTask;
use App\Models\Service;
use App\Models\User;
use App\Notifications\CatalogAutomationReminderNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class SendReminders extends Command
{
    protected $signature = 'services:send-reminders';

    protected $description = 'Send idempotent internal task and client follow-up reminders (Email & In-App) for active services';

    public function handle(): int
    {
        $lock = Cache::lock('command:services:send-reminders', 300);
        if (! $lock->get()) {
            $this->warn('Another services:send-reminders process is already running.');
            return self::SUCCESS;
        }

        try {
            $this->info('Running service reminder automation...');

            $tz = config('app.timezone', 'Asia/Manila');
            $today = now($tz)->startOfDay();
            $processed = 0;

            $recipients = $this->eligibleRecipients();

            // 1. Operational Task reminders (Internal Due + Client Follow-up)
            if (Schema::hasTable('operational_tasks') && Schema::hasTable('task_reminders')) {
                $tasks = OperationalTask::query()
                    ->whereNotNull('due_date')
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->with([
                        'engagementPeriod.serviceVersion.service',
                        'engagement.serviceVersion.service',
                        'assignedUser',
                    ])
                    ->get();

                foreach ($tasks as $task) {
                    $version = $task->engagementPeriod?->serviceVersion
                        ?? $task->engagement?->serviceVersion;

                    if (! $version) {
                        continue;
                    }

                    $dueDate = Carbon::parse($task->due_date, $tz)->startOfDay();
                    $channel = strtolower(trim((string) $version->notification_channel));
                    $cadence = strtolower(trim((string) $version->client_reminder_cadence));
                    $validChannel = in_array($channel, ['app_only', 'email_only', 'email_and_app'], true);

                    if (! $validChannel) {
                        continue;
                    }

                    $taskRecipients = $recipients;
                    if ($task->assignedUser && ! $taskRecipients->contains('id', $task->assignedUser->id)) {
                        $taskRecipients = $taskRecipients->push($task->assignedUser);
                    }

                    // Internal reminder trigger (days before due)
                    $internalEnabled = $version->send_due_reminders !== false;
                    if ($internalEnabled) {
                        $triggerDays = max(0, (int) ($version->internal_reminder_days ?? 3));
                        $internalDate = $dueDate->copy()->subDays($triggerDays);

                        if ($today->greaterThanOrEqualTo($internalDate)) {
                            if ($this->sendTaskOnce(
                                task: $task,
                                serviceId: (int) ($version->service_id ?? 0),
                                serviceName: (string) ($version->service?->name ?? 'Service'),
                                dueDate: $dueDate,
                                reminderType: 'internal',
                                label: 'Service Task Reminder',
                                recipients: $taskRecipients,
                                channel: $channel,
                                today: $today,
                                includeClientEmails: false
                            )) {
                                $processed++;
                            }
                        }
                    }

                    // Client follow-up cadence
                    $intervalDays = $this->cadenceIntervalDays($cadence);
                    if ($intervalDays === null || $today->lt($dueDate)) {
                        continue;
                    }

                    $lastFollowup = DB::table('task_reminders')
                        ->where('operational_task_id', $task->id)
                        ->where('reminder_type', 'client_followup')
                        ->whereDate('target_due_date', $dueDate->toDateString())
                        ->orderByDesc('created_at')
                        ->first();

                    if ($lastFollowup) {
                        $nextDate = Carbon::parse($lastFollowup->created_at, $tz)->startOfDay()->addDays($intervalDays);
                        if ($today->lt($nextDate)) {
                            continue;
                        }
                    }

                    if ($this->sendTaskOnce(
                        task: $task,
                        serviceId: (int) ($version->service_id ?? 0),
                        serviceName: (string) ($version->service?->name ?? 'Service'),
                        dueDate: $dueDate,
                        reminderType: 'client_followup',
                        label: 'Service Client Follow-up',
                        recipients: $taskRecipients,
                        channel: $channel,
                        today: $today,
                        includeClientEmails: true
                    )) {
                        $processed++;
                    }
                }
            }

            // 2. Active Service client follow-ups for connected Deals (even if no operational_tasks exist yet)
            if (Schema::hasTable('services') && Schema::hasTable('service_versions') && Schema::hasTable('deals')) {
                $services = Service::query()
                    ->whereIn('status', ['active', 'approved'])
                    ->with('activeVersion')
                    ->get();

                foreach ($services as $service) {
                    $version = $service->activeVersion;
                    if (! $version) {
                        continue;
                    }

                    $channel = strtolower(trim((string) $version->notification_channel));
                    $cadence = strtolower(trim((string) $version->client_reminder_cadence));
                    $intervalDays = $this->cadenceIntervalDays($cadence);

                    if ($intervalDays === null || ! in_array($channel, ['app_only', 'email_only', 'email_and_app'], true)) {
                        continue;
                    }

                    $clientEmails = $this->resolveClientEmailsForService((int) $service->id);
                    if ($clientEmails === []) {
                        continue;
                    }

                    $dedupKey = sprintf('service-client-followup:%d:%s', $service->id, $today->toDateString());
                    if (! Cache::add($dedupKey, true, now()->addDays($intervalDays))) {
                        continue;
                    }

                    $serviceUrl = Route::has('services.workspace')
                        ? route('services.workspace', ['service' => $service->id, 'mode' => 'view'])
                        : '/services';

                    // Notify internal staff according to channel
                    foreach ($recipients as $user) {
                        $this->safeNotify($user, new CatalogAutomationReminderNotification(
                            title: 'Service Client Follow-up: ' . ($service->name ?: ('Service #' . $service->id)),
                            message: sprintf(
                                'Scheduled %s client follow-up triggered for %s (%d connected client email%s).',
                                str_replace('_', ' ', $cadence),
                                $service->name ?: ('Service #' . $service->id),
                                count($clientEmails),
                                count($clientEmails) === 1 ? '' : 's'
                            ),
                            url: $serviceUrl,
                            module: 'Services',
                            channel: $channel,
                            actionText: 'Open Service Workspace',
                            icon: 'fa-bell'
                        ));
                    }

                    // Send real email to connected client contacts if channel includes email
                    if (in_array($channel, ['email_only', 'email_and_app'], true)) {
                        foreach ($clientEmails as $email) {
                            $this->safeMailClient($email, new CatalogAutomationReminderNotification(
                                title: 'Follow-up Reminder: ' . ($service->name ?: 'Your Service'),
                                message: sprintf(
                                    'This is a scheduled follow-up reminder regarding your ongoing service (%s) with John Kelly & Company. Please reply if you have pending requirements or updates.',
                                    $service->name ?: 'Service Engagement'
                                ),
                                url: null,
                                module: 'Services',
                                channel: 'email_only',
                                footerNote: 'This is an automated reminder based on your service schedule.'
                            ));
                        }
                    }

                    $processed++;
                }
            }

            $this->info("Reminder automation completed. Processed: {$processed}");
            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function cadenceIntervalDays(string $cadence): ?int
    {
        return match ($cadence) {
            'daily' => 1,
            'every_3_days', 'every 3 days' => 3,
            'weekly' => 7,
            default => null,
        };
    }

    private function eligibleRecipients()
    {
        return User::query()
            ->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            })
            ->whereNull('disabled_at')
            ->whereNull('archived_at')
            ->get()
            ->filter(fn (User $u) => ! $u->isClient() && ($u->isAdmin() || $u->isSuperAdmin() || $u->hasPermission('access_services')))
            ->values();
    }

    private function resolveClientEmailsForService(int $serviceId): array
    {
        if ($serviceId <= 0 || ! Schema::hasTable('deals') || ! Schema::hasColumn('deals', 'services')) {
            return [];
        }

        $emails = [];
        $deals = Deal::query()
            ->with('contact')
            ->whereNotNull('services')
            ->get();

        foreach ($deals as $deal) {
            $raw = $deal->services;
            $items = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : []);
            if (! is_array($items)) {
                continue;
            }

            $matched = false;
            foreach ($items as $item) {
                $id = is_array($item) ? ($item['id'] ?? $item['service_id'] ?? null) : (is_numeric($item) ? (int) $item : null);
                if ((int) $id === $serviceId) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                continue;
            }

            $candidates = [
                $deal->email ?? null,
                $deal->contact?->email ?? null,
            ];

            foreach ($candidates as $candidate) {
                if (is_string($candidate) && filter_var(trim($candidate), FILTER_VALIDATE_EMAIL)) {
                    $emails[strtolower(trim($candidate))] = trim($candidate);
                }
            }
        }

        return array_values($emails);
    }

    private function sendTaskOnce(
        OperationalTask $task,
        int $serviceId,
        string $serviceName,
        Carbon $dueDate,
        string $reminderType,
        string $label,
        $recipients,
        string $channel,
        Carbon $today,
        bool $includeClientEmails
    ): bool {
        $claimed = DB::transaction(function () use ($task, $dueDate, $reminderType, $today) {
            $alreadySentToday = DB::table('task_reminders')
                ->where('operational_task_id', $task->id)
                ->where('reminder_type', $reminderType)
                ->whereDate('target_due_date', $dueDate->toDateString())
                ->whereDate('created_at', $today->toDateString())
                ->exists();

            if ($alreadySentToday) {
                return false;
            }

            DB::table('task_reminders')->insert([
                'operational_task_id' => $task->id,
                'reminder_type' => $reminderType,
                'target_due_date' => $dueDate->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        });

        if (! $claimed) {
            return false;
        }

        $url = ($serviceId > 0 && Route::has('services.workspace'))
            ? route('services.workspace', ['service' => $serviceId, 'mode' => 'view'])
            : (Route::has('services.index') ? route('services.index') : '/services');

        $message = "{$serviceName}: {$task->title} (Due {$dueDate->toDateString()})";

        foreach ($recipients as $user) {
            $this->safeNotify($user, new CatalogAutomationReminderNotification(
                title: $label,
                message: $message,
                url: $url,
                module: 'Services',
                channel: $channel,
                actionText: 'Open Service',
                icon: 'fa-bell'
            ));
        }

        if ($includeClientEmails && in_array($channel, ['email_only', 'email_and_app'], true) && $serviceId > 0) {
            foreach ($this->resolveClientEmailsForService($serviceId) as $email) {
                $this->safeMailClient($email, new CatalogAutomationReminderNotification(
                    title: 'Client Follow-up: ' . $serviceName,
                    message: "This is a follow-up reminder for {$serviceName} ({$task->title}, due {$dueDate->toDateString()}). Please let us know if you have any pending documents or questions.",
                    url: null,
                    module: 'Services',
                    channel: 'email_only',
                    footerNote: 'Automated follow-up from John Kelly & Company (ORDO).'
                ));
            }
        }

        return true;
    }

    private function safeNotify(User $user, CatalogAutomationReminderNotification $notification): void
    {
        try {
            $user->notify($notification);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch service automation reminder to user.', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function safeMailClient(string $email, CatalogAutomationReminderNotification $notification): void
    {
        try {
            Notification::route('mail', $email)->notify($notification);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch service client follow-up email.', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
