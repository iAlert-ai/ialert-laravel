<?php

declare(strict_types=1);

namespace IAlert\Laravel\Tests;

use IAlert\Laravel\Facades\IAlert;
use IAlert\Laravel\PushMessage;
use Illuminate\Foundation\Auth\User;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

final class ChannelTest extends TestCase
{
    public function test_a_model_is_reached_by_its_key(): void
    {
        $fake = IAlert::fake();

        $this->user(42)->notify(new OrderShipped);

        $fake->assertSentTo(42);
        $fake->assertSent(fn (array $message): bool => $message['title'] === 'Shipped');
    }

    public function test_a_model_can_name_another_id(): void
    {
        $fake = IAlert::fake();
        $user = new class extends User
        {
            use Notifiable;

            public function routeNotificationForIAlert(): string
            {
                return 'uuid-1';
            }
        };

        $user->notify(new OrderShipped);

        $fake->assertSentTo('uuid-1');
    }

    public function test_an_audience_in_the_message_wins(): void
    {
        $fake = IAlert::fake();

        $this->user(42)->notify(new OrderShipped(PushMessage::make('News')->toTags(['plan' => 'pro'])));

        $fake->assertSent(fn (array $message): bool => $message['target'] === ['type' => 'tags', 'tags' => ['plan' => 'pro']]);
    }

    public function test_on_demand_notifications_name_their_recipient(): void
    {
        $fake = IAlert::fake();

        Notifications::route('ialert', ['a', 'b'])->notify(new OrderShipped);

        $fake->assertSentTo('b');
    }

    public function test_nobody_is_reached_without_an_id_or_a_message(): void
    {
        $fake = IAlert::fake();

        $this->user(null)->notify(new OrderShipped);
        $this->user(42)->notify(new OrderShipped(skip: true));

        $fake->assertNothingSent();
    }

    public function test_repeating_a_queued_notification_uses_the_same_key(): void
    {
        $fake = IAlert::fake();
        $notification = new OrderShipped;
        $notification->id = 'fixed';
        $user = $this->user(42);

        foreach ([1, 2] as $attempt) {
            Notifications::driver('ialert')->send($user, $notification);
        }
        Notifications::driver('ialert')->send($this->user(43), $notification);

        [$first, $again, $other] = array_map(fn (PushMessage $message): ?string => $message->getIdempotencyKey(), $fake->sent());
        $this->assertSame($first, $again);
        $this->assertNotSame($first, $other);
    }

    private function user(?int $id): User
    {
        $user = new class extends User
        {
            use Notifiable;
        };

        return $user->forceFill(['id' => $id]);
    }
}

final class OrderShipped extends Notification
{
    public function __construct(private readonly ?PushMessage $message = null, private readonly bool $skip = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['ialert'];
    }

    public function toIAlert(object $notifiable): ?PushMessage
    {
        return $this->skip ? null : ($this->message ?? PushMessage::make('Shipped'));
    }
}
