<?php

declare(strict_types=1);

namespace IAlert\Laravel\Tests;

use IAlert\Laravel\Events\AuthRequestResponded;
use IAlert\Laravel\Events\DeliveryConfirmed;
use IAlert\Laravel\Events\WebhookReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class WebhookTest extends TestCase
{
    public function test_a_signed_event_is_dispatched_once(): void
    {
        Event::fake([DeliveryConfirmed::class]);
        $body = ['id' => 'e1', 'type' => 'delivery.delivered', 'data' => ['notification_id' => 'n1', 'device_id' => 'd1']];

        $this->deliver($body)->assertOk();
        $this->deliver($body)->assertOk()->assertJson(['duplicate' => true]);

        Event::assertDispatchedTimes(DeliveryConfirmed::class, 1);
        Event::assertDispatched(DeliveryConfirmed::class, fn (DeliveryConfirmed $event): bool => $event->get('device_id') === 'd1');
    }

    public function test_an_answer_to_a_login_approval_has_its_own_event(): void
    {
        Event::fake([AuthRequestResponded::class]);

        $this->deliver(['id' => 'e1', 'type' => 'auth_request.responded', 'data' => ['status' => 'denied']])->assertOk();

        Event::assertDispatched(AuthRequestResponded::class, fn (AuthRequestResponded $event): bool => ! $event->isApproved());
    }

    public function test_types_added_later_still_arrive(): void
    {
        Event::fake([WebhookReceived::class]);

        $this->deliver(['id' => 'e1', 'type' => 'something.new', 'data' => []])->assertOk();

        Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $event): bool => $event->type === 'something.new');
    }

    public function test_an_event_is_processed_again_after_a_listener_failed(): void
    {
        $attempts = 0;
        Event::listen(DeliveryConfirmed::class, function () use (&$attempts): void {
            if (++$attempts === 1) {
                throw new RuntimeException('Database is down.');
            }
        });
        $body = ['id' => 'e1', 'type' => 'delivery.delivered', 'data' => []];

        $this->deliver($body)->assertServerError();
        $this->deliver($body)->assertOk();

        $this->assertSame(2, $attempts);
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('forgeries')]
    public function test_a_request_i_alert_did_not_sign_is_refused(array $headers): void
    {
        Event::fake();

        $this->deliver(['id' => 'e1', 'type' => 'delivery.delivered', 'data' => []], $headers)->assertForbidden();

        Event::assertNotDispatched(DeliveryConfirmed::class);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function forgeries(): array
    {
        $old = (string) (time() - 301);

        return [
            'wrong signature' => [['X-iAlert-Signature' => 'v1='.str_repeat('0', 64)]],
            'no signature' => [['X-iAlert-Signature' => '']],
            'no timestamp' => [['X-iAlert-Timestamp' => '']],
            'a replay' => [[
                'X-iAlert-Timestamp' => $old,
                'X-iAlert-Signature' => 'v1='.hash_hmac('sha256', $old.'.{"id":"e1","type":"delivery.delivered","data":[]}', 'whsec_new'),
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function deliver(array $body, array $headers = []): TestResponse
    {
        $json = json_encode($body, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();

        return $this->call('POST', '/ialert/webhook', server: $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-iAlert-Timestamp' => $timestamp,
            'X-iAlert-Signature' => 'v1='.hash_hmac('sha256', $timestamp.'.'.$json, 'whsec_new'),
            ...$headers,
        ]), content: $json);
    }
}
