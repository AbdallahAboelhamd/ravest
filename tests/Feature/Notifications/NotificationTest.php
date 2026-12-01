<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Billing\Events\PaymentConfirmed;
use Modules\Notifications\Jobs\SendFcmNotification;
use Modules\Notifications\Listeners\NotifyCustomerOnPaymentConfirmed;
use Modules\Notifications\Models\Notification;
use Modules\Notifications\Services\NotificationService;
use Modules\Orders\Database\Factories\OrderFactory;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_push_creates_an_in_app_row_and_queues_the_fcm_job(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $notification = app(NotificationService::class)->push(
            $user->id,
            'payment_confirmed',
            'تم تأكيد الدفع',
            'Payment confirmed',
            'تم استلام دفعتك.',
            'Your payment was received.',
            ['order_id' => 1],
        );

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'user_id' => $user->id,
            'type' => 'payment_confirmed',
        ]);
        Queue::assertPushed(SendFcmNotification::class, fn (SendFcmNotification $job) => $job->notificationId === $notification->id);
    }

    public function test_a_confirmed_payment_notifies_the_order_customer(): void
    {
        $customer = User::factory()->create();
        $order = OrderFactory::new()->create(['customer_id' => $customer->id]);

        // Invoke the listener directly: PaymentConfirmed is
        // ShouldDispatchAfterCommit and never fires inside the test transaction.
        app(NotifyCustomerOnPaymentConfirmed::class)->handle(new PaymentConfirmed(
            1,
            $order->id,
            'charge',
            Money::of('3.00'),
        ));

        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'type' => 'payment_confirmed',
        ]);
    }

    public function test_a_customer_can_mark_their_own_notification_read(): void
    {
        $user = User::factory()->create();
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'payment_confirmed',
            'title_ar' => 'عنوان',
            'title_en' => 'Title',
            'body_ar' => 'نص',
            'body_en' => 'Body',
            'data' => [],
        ]);

        $this->actingAs($user)
            ->postJson("/api/v1/customer/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('read_at', $notification->refresh()->read_at->toIso8601String());

        $this->assertNotNull($notification->refresh()->read_at);
    }

    public function test_marking_read_is_idempotent_and_keeps_the_first_timestamp(): void
    {
        $user = User::factory()->create();
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'payment_confirmed',
            'title_ar' => 'عنوان',
            'title_en' => 'Title',
            'body_ar' => 'نص',
            'body_en' => 'Body',
            'data' => [],
        ]);

        $this->actingAs($user)->postJson("/api/v1/customer/notifications/{$notification->id}/read")->assertOk();
        $firstReadAt = $notification->refresh()->read_at;

        $this->actingAs($user)->postJson("/api/v1/customer/notifications/{$notification->id}/read")->assertOk();
        $this->assertTrue($firstReadAt->equalTo($notification->refresh()->read_at));
    }

    public function test_a_customer_cannot_read_someone_elses_notification(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $notification = Notification::create([
            'user_id' => $owner->id,
            'type' => 'payment_confirmed',
            'title_ar' => 'عنوان',
            'title_en' => 'Title',
            'body_ar' => 'نص',
            'body_en' => 'Body',
            'data' => [],
        ]);

        $this->actingAs($other)
            ->postJson("/api/v1/customer/notifications/{$notification->id}/read")
            ->assertForbidden();
    }
}
