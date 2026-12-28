<?php

declare(strict_types=1);

namespace IAlert\Laravel\Tests;

use IAlert\Laravel\Exceptions\IAlertException;
use IAlert\Laravel\Exceptions\MissingConfiguration;
use IAlert\Laravel\Facades\IAlert;
use IAlert\Laravel\PushMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;

final class ClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_a_message_is_sent_with_the_documented_fields(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 'n1', 'status' => 'queued', 'stats' => ['targeted' => 0]]], 202)]);

        $sent = IAlert::send(PushMessage::make('Shipped', 'Order 42 is on its way')
            ->url('myshop://orders/42')
            ->from('Sara', 'https://cdn.test/7.jpg')
            ->data(['order_id' => 42])
            ->ttl(3600)
            ->collapse('order-42')
            ->onlyOn('android', 'ios')
            ->scheduleAt(new \DateTimeImmutable('2027-01-01T08:00:00Z'))
            ->toUsers([42, 42, 'user-7']));

        $this->assertSame('n1', $sent->id());
        Http::assertSent(function (Request $request): bool {
            $this->assertSame('https://ialert.test/api/v1/notifications', $request->url());
            $this->assertSame('POST', $request->method());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer ia_sk_test'));
            $this->assertNotEmpty($request->header('Idempotency-Key')[0]);
            $this->assertEquals([
                'title' => 'Shipped',
                'body' => 'Order 42 is on its way',
                'url' => 'myshop://orders/42',
                'sender' => ['name' => 'Sara', 'avatar' => 'https://cdn.test/7.jpg'],
                'data' => ['order_id' => 42],
                'ttl' => 3600,
                'collapse_id' => 'order-42',
                'platforms' => ['android', 'ios'],
                'scheduled_at' => '2027-01-01T08:00:00+00:00',
                'target' => ['type' => 'external_user_ids', 'external_user_ids' => ['42', 'user-7']],
            ], $request->data());

            return true;
        });
    }

    public function test_a_retried_send_keeps_its_idempotency_key(): void
    {
        Http::fakeSequence()->push(['message' => 'Busy'], 503)->push([], 429, ['Retry-After' => '3'])->push(['data' => ['id' => 'n1']], 202);

        IAlert::send(PushMessage::make('Hi')->toEveryone());

        $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertCount(3, $keys);
        $this->assertCount(1, $keys->unique());
    }

    public function test_a_refused_request_is_not_repeated_and_explains_itself(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Monthly quota used.', 'code' => 'quota_exceeded'], 402)]);

        try {
            IAlert::send(PushMessage::make('Hi')->toEveryone());
            $this->fail('No exception.');
        } catch (IAlertException $error) {
            $this->assertTrue($error->isQuotaExceeded());
            $this->assertFalse($error->isRetryable());
            $this->assertSame(402, $error->status);
            $this->assertSame('Monthly quota used.', $error->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_a_connection_error_is_reported_as_retryable(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        try {
            IAlert::notification('n1');
            $this->fail('No exception.');
        } catch (IAlertException $error) {
            $this->assertSame('connection_failed', $error->errorCode);
            $this->assertTrue($error->isRetryable());
        }
    }

    public function test_a_message_needs_an_audience(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IAlert::send(PushMessage::make('Hi'));
    }

    public function test_an_empty_audience_never_becomes_everyone(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PushMessage::make('Hi')->toUsers([]);
    }

    public function test_only_confirmed_devices_count_as_delivered(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 'n1', 'status' => 'completed', 'stats' => [
            'targeted' => 10,
            'stages' => ['accepted' => 4, 'delivered' => 3, 'read' => 1, 'clicked' => 1, 'failed' => 1],
        ]]])]);

        $notification = IAlert::notification('n1');

        $this->assertSame(5, $notification->delivered());
        $this->assertSame(4, $notification->stages()['accepted']);
    }

    public function test_devices_are_read_page_by_page(): void
    {
        Http::fakeSequence()
            ->push(['data' => [['id' => 'd1'], ['id' => 'd2']], 'meta' => ['next_cursor' => 'abc']])
            ->push(['data' => [['id' => 'd3']], 'meta' => ['next_cursor' => null]]);

        $this->assertSame(['d1', 'd2', 'd3'], IAlert::devices(userId: '42', subscribed: true)->map->id()->all());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'external_user_id=42&subscribed=1&per_page=100&cursor=abc'));
    }

    public function test_a_login_approval_is_requested_once_and_carries_the_code(): void
    {
        Http::fakeSequence()->push(['data' => ['id' => 'a1', 'status' => 'pending', 'external_user_id' => '42'], 'code' => '47'], 201)->push(['message' => 'Down'], 500);

        $approval = IAlert::requestLoginApproval(42, ['city' => 'Berlin']);
        $this->assertSame('47', $approval->code());
        $this->assertTrue($approval->isPending());
        $this->assertFalse($approval->isApproved());

        try {
            IAlert::requestLoginApproval(42);
            $this->fail('No exception.');
        } catch (IAlertException) {
            Http::assertSentCount(2);
        }
    }

    public function test_ids_cannot_change_the_path(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);

        IAlert::device('../notifications');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ialert.test/api/v1/devices/..%2Fnotifications');
    }

    public function test_the_web_config_signs_the_user_and_never_exposes_a_secret_key(): void
    {
        $this->assertSame([
            'publicKey' => 'ia_pk_test',
            'externalUserId' => '42',
            'externalUserHash' => hash_hmac('sha256', '42', 'ia_id_test'),
        ], IAlert::webConfig(42));
        $this->assertSame(['publicKey' => 'ia_pk_test', 'externalUserId' => null], IAlert::webConfig());

        config(['ialert.public_key' => 'ia_sk_test']);
        $this->app->forgetScopedInstances();
        IAlert::clearResolvedInstances();
        $this->expectException(MissingConfiguration::class);
        IAlert::webConfig();
    }

    public function test_a_missing_key_says_what_to_set(): void
    {
        config(['ialert.secret_key' => null]);
        $this->expectExceptionMessage('IALERT_SECRET_KEY');

        IAlert::app();
    }

    public function test_the_check_command_reports_the_app(): void
    {
        Http::fake(['*/app' => Http::response(['data' => ['public_id' => 'x', 'name' => 'Shop']]), '*/notifications' => Http::response(['data' => ['id' => 'n1']], 202)]);

        $this->artisan('ialert:check', ['--user' => '42'])->expectsOutputToContain('Shop')->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_the_check_command_fails_on_a_bad_key(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Invalid API key.', 'code' => 'invalid_api_key'], 401)]);

        $this->artisan('ialert:check')->expectsOutputToContain('Invalid API key.')->assertFailed();
    }
}
