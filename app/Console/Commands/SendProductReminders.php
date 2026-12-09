<?php

namespace App\Console\Commands;

use App\Models\Deal;
use App\Models\Product;
use App\Models\User;
use App\Notifications\CatalogAutomationReminderNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class SendProductReminders extends Command
{
    protected $signature = 'products:send-reminders';

    protected $description = 'Automatically sends idempotent follow-up reminders (Email & In-App) for products based on their cadence';

    public function handle(): int
    {
        $lock = Cache::lock('command:products:send-reminders', 300);
        if (! $lock->get()) {
            $this->warn('Another products:send-reminders process is already running.');
            return self::SUCCESS;
        }

        try {
            if (! Schema::hasTable('products')) {
                return self::SUCCESS;
            }

            $tz = config('app.timezone', 'Asia/Manila');
            $now = now($tz);
            $sent = 0;

            $products = Product::query()
                ->whereNotNull('client_followup_cadence')
                ->whereIn('notification_channel', ['app_only', 'email_only', 'email_and_app'])
                ->get();

            $recipients = User::query()
                ->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                })
                ->whereNull('disabled_at')
                ->whereNull('archived_at')
                ->get()
                ->filter(fn (User $u) => ! $u->isClient() && ($u->isAdmin() || $u->isSuperAdmin() || $u->hasPermission('access_product')))
                ->values();

            foreach ($products as $product) {
                $cadence = strtolower(trim((string) $product->client_followup_cadence));
                $channel = strtolower(trim((string) $product->notification_channel));
                $intervalDays = match ($cadence) {
                    'daily' => 1,
                    'every_3_days', 'every 3 days' => 3,
                    'weekly' => 7,
                    default => null,
                };

                if ($intervalDays === null || ! in_array($channel, ['app_only', 'email_only', 'email_and_app'], true)) {
                    continue;
                }

                $lastUpdated = Carbon::parse($product->updated_at, $tz);
                if ($lastUpdated->diffInDays($now) < $intervalDays) {
                    continue;
                }

                $dedupKey = sprintf('product-reminder:%d:%s', $product->id, $now->toDateString());
                if (! Cache::add($dedupKey, true, now()->addDays($intervalDays))) {
                    continue;
                }

                $productName = $product->name ?? $product->product_name ?? $product->short_name ?? ('Product #' . $product->id);
                $url = Route::has('products.workspace')
                    ? route('products.workspace', ['id' => $product->id, 'mode' => 'view'])
                    : (Route::has('products.index') ? route('products.index') : '/products');

                foreach ($recipients as $recipient) {
                    try {
                        $recipient->notify(new CatalogAutomationReminderNotification(
                            title: 'Product Follow-up Reminder: ' . $productName,
                            message: sprintf(
                                'Scheduled %s follow-up reminder for product %s.',
                                str_replace('_', ' ', $cadence),
                                $productName
                            ),
                            url: $url,
                            module: 'Products',
                            channel: $channel,
                            actionText: 'Open Product Workspace',
                            icon: 'fa-box'
                        ));
                    } catch (\Throwable $e) {
                        Log::warning('Failed to dispatch product reminder to user.', [
                            'product_id' => $product->id,
                            'user_id' => $recipient->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                if (in_array($channel, ['email_only', 'email_and_app'], true)) {
                    foreach ($this->resolveClientEmailsForProduct((int) $product->id) as $email) {
                        try {
                            Notification::route('mail', $email)->notify(new CatalogAutomationReminderNotification(
                                title: 'Follow-up Reminder: ' . $productName,
                                message: sprintf(
                                    'This is a scheduled follow-up reminder regarding %s from John Kelly & Company. Please reply if you need assistance or have pending requirements.',
                                    $productName
                                ),
                                url: null,
                                module: 'Products',
                                channel: 'email_only',
                                footerNote: 'This is an automated reminder based on your product schedule.'
                            ));
                        } catch (\Throwable $e) {
                            Log::warning('Failed to dispatch product client follow-up email.', [
                                'product_id' => $product->id,
                                'email' => $email,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }

                $sent++;
            }

            $this->info("Product reminders dispatch completed successfully. Sent: {$sent}");
            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function resolveClientEmailsForProduct(int $productId): array
    {
        if ($productId <= 0 || ! Schema::hasTable('deals') || ! Schema::hasColumn('deals', 'products')) {
            return [];
        }

        $emails = [];
        $deals = Deal::query()
            ->with('contact')
            ->whereNotNull('products')
            ->get();

        foreach ($deals as $deal) {
            $raw = $deal->products;
            $items = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : []);
            if (! is_array($items)) {
                continue;
            }

            $matched = false;
            foreach ($items as $item) {
                $id = is_array($item) ? ($item['id'] ?? $item['product_id'] ?? null) : (is_numeric($item) ? (int) $item : null);
                if ((int) $id === $productId) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                continue;
            }

            foreach ([$deal->email ?? null, $deal->contact?->email ?? null] as $candidate) {
                if (is_string($candidate) && filter_var(trim($candidate), FILTER_VALIDATE_EMAIL)) {
                    $emails[strtolower(trim($candidate))] = trim($candidate);
                }
            }
        }

        return array_values($emails);
    }
}
