<?php

namespace Modules\Admin\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Billing\Models\Payment;
use Modules\Engagement\Models\SupportTicket;
use Modules\Orders\Models\Order;

/**
 * GDPR-style data requests: full export as JSON, or anonymization that
 * keeps financial/order history intact while stripping personal data.
 */
class DataRequestService
{
    /** @return array<string, mixed> */
    public function exportUserData(User $user): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'locale' => $user->locale,
                'status' => $user->status,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'addresses' => DB::table('addresses')->where('user_id', $user->id)->get()->all(),
            'orders' => Order::query()->where('customer_id', $user->id)
                ->get(['id', 'order_number', 'status', 'payment_status', 'total', 'cash_amount_due', 'created_at', 'completed_at'])
                ->all(),
            'payments' => Payment::query()->where('user_id', $user->id)
                ->get(['id', 'type', 'gateway', 'amount', 'refunded_amount', 'currency', 'status', 'paid_at', 'created_at'])
                ->all(),
            'support_tickets' => SupportTicket::query()->where('user_id', $user->id)
                ->get(['id', 'subject', 'category', 'priority', 'status', 'created_at', 'resolved_at'])
                ->all(),
        ];
    }

    /**
     * Anonymize PII in place — orders/payments/ratings stay linked to the
     * user id so financial history is preserved for audit.
     */
    public function anonymize(User $user): void
    {
        $user->forceFill([
            'name' => 'Deleted User',
            'email' => "deleted-{$user->id}@deleted.invalid",
            'email_verified_at' => null,
            'phone' => null,
            'avatar' => null,
            'password' => Str::random(40),
            'status' => 'suspended',
            'notification_preferences' => null,
            'remember_token' => null,
        ])->save();

        DB::table('addresses')->where('user_id', $user->id)->delete();
        DB::table('devices')->where('user_id', $user->id)->delete();
        $user->tokens()->delete();
    }
}
