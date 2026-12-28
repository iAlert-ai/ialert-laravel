# iAlert for Laravel

Official Laravel SDK for [iAlert](https://ialert.ir/en): push notifications for Android, iOS and the web through FCM, APNs and Web Push, with iAlert's own channel as the fallback when a provider cannot be reached.

- A notification channel: add `'ialert'` to `via()`.
- A fluent client for broadcasts, scheduling, devices, login approvals and live activities.
- Webhooks as Laravel events, signature checked.
- Retries that never send the same message twice.

Requires PHP 8.2+ and Laravel 11, 12 or 13.

## Install

```bash
composer require ialert/laravel
```

Create the keys in the iAlert panel (**App → API keys**) and add them to `.env`:

```dotenv
IALERT_SECRET_KEY=ia_sk_live_...
IALERT_PUBLIC_KEY=ia_pk_live_...      # only for the web SDK in your pages
IALERT_IDENTITY_SECRET=...            # App → Verified users
IALERT_WEBHOOK_SECRET=whsec_...       # App → Webhooks
```

Only the secret key is required. Check the setup, and send yourself a test:

```bash
php artisan ialert:check --user=42
```

To change timeouts, retries or the webhook path, publish the config file:

```bash
php artisan vendor:publish --tag=ialert-config
```

## Send from a Laravel notification

```php
use IAlert\Laravel\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class OrderShipped extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private Order $order) {}

    public function via(object $notifiable): array
    {
        return ['ialert'];
    }

    public function toIAlert(object $notifiable): PushMessage
    {
        return PushMessage::make('Order shipped', "Order {$this->order->number} is on its way.")
            ->url("myshop://orders/{$this->order->id}")
            ->collapse("order-{$this->order->id}");
    }
}

$user->notify(new OrderShipped($order));
```

The message goes to every device registered with the user's id. If your apps register another id, name it on the model:

```php
public function routeNotificationForIAlert(): string
{
    return $this->uuid;
}
```

Return `null` from `toIAlert()` to skip a user. Without a model: `Notification::route('ialert', 'user-42')->notify(…)`.

Queue your notifications (`ShouldQueue`). When a queued job is tried again, iAlert recognizes the message and does not send it a second time.

## Send with the facade

```php
use IAlert\Laravel\Facades\IAlert;
use IAlert\Laravel\PushMessage;

IAlert::send(PushMessage::make('Hello', 'Welcome back')->toUsers([1, 2, 3]));

IAlert::send(PushMessage::make('Sale')->toTags(['plan' => 'pro'])->onlyOn('web'));

$sent = IAlert::send(
    PushMessage::make('Good morning')
        ->toEveryone()
        ->scheduleAt(now()->addDay())
        ->idempotencyKey('morning-2027-01-01'),
);

IAlert::cancel($sent->id());
```

| Method | |
| --- | --- |
| `toUsers()`, `toDevices()`, `toTags()`, `toEveryone()` | who receives it (required) |
| `title()`, `body()`, `image()`, `url()` | what is shown, and what a tap opens |
| `from($name, $avatar, $id)` | show it as a chat message from a person |
| `data([...])` | your own payload; without title and body the push is silent |
| `sound()`, `silent()`, `highPriority()`, `normalPriority()` | how it arrives |
| `ttl()`, `collapse()`, `scheduleAt()`, `onlyOn()` | how long, replacing what, when, where |
| `idempotencyKey()` | the same key sends once, however often you call it |

## Did it arrive?

`send()` returns when iAlert has taken the message, not when it was delivered. Look it up later, or listen for webhooks:

```php
$notification = IAlert::notification($id);

$notification->status();      // queued, processing, completed, ...
$notification->stages();      // ['accepted' => 40, 'delivered' => 55, 'clicked' => 3, 'failed' => 2, ...]
$notification->delivered();   // devices that confirmed it
```

`accepted` means that Apple, Google or the browser's push service took the message; they never say whether it reached the device. Only `delivered`, `read` and `clicked` come from the device itself.

## Webhooks

Set `IALERT_WEBHOOK_SECRET` and enter `https://your-app.com/ialert/webhook` in the panel (**App → Webhooks**). The package registers the route, checks signature and age, drops duplicates and dispatches an event:

| Webhook | Event in `IAlert\Laravel\Events` |
| --- | --- |
| `notification.completed` | `NotificationCompleted` |
| `notification.canceled` | `NotificationCanceled` |
| `delivery.delivered` | `DeliveryConfirmed` |
| `delivery.clicked` | `DeliveryClicked` |
| `auth_request.responded` | `AuthRequestResponded` |
| `device.unsubscribed` | `DeviceUnsubscribed` |
| anything newer | `WebhookReceived` |

```php
Event::listen(function (DeliveryClicked $event) {
    Campaign::recordClick($event->get('notification_id'), $event->get('external_user_id'));
});
```

iAlert waits 10 seconds for an answer, so queue slow listeners. If a listener throws, iAlert sends the event again. Duplicates are remembered in your default cache store: use a shared one (Redis, database) when you run several servers.

The route has no `web` middleware, so CSRF protection does not apply. If you cache routes, run `php artisan route:cache` after setting the secret.

## Web push in your pages

Install [`ialert-web`](https://www.npmjs.com/package/ialert-web), copy its `service-worker.js` to `public/ialert-sw.js`, and pass the signed-in user from Blade:

```blade
<script>window.ialertConfig = @json(\IAlert\Laravel\Facades\IAlert::webConfig(auth()->id()));</script>
```

```js
import { IAlert } from "ialert-web";

IAlert.init(window.ialertConfig);
```

With `IALERT_IDENTITY_SECRET` set, `webConfig()` also signs the user id, so nobody can register as another user. For your mobile apps, return `IAlert::identityHash($user->id)` from your API and give it to the SDK together with the user id.

## Approve a sign-in on the phone

```php
$approval = IAlert::requestLoginApproval($user->id, ['ip' => $request->ip(), 'city' => 'Berlin']);

session(['approval' => $approval->id()]);
return view('auth.approve', ['number' => $approval->code()]);  // the user types this number on the phone
```

```php
// polled by the login page
$approval = IAlert::loginApproval(session('approval'));

if ($approval->isApproved() && $approval->userId() === (string) $user->id) {
    Auth::login($user);
}
```

Keep the approval id in the session rather than in the page, and accept each approval once. Only [verified devices](https://ialert.ir/en/docs) are asked.

## Live activities

```php
$channel = IAlert::createLiveActivityChannel('Final');

IAlert::updateLiveActivity($channel->id(), ['home' => 2, 'away' => 1], ['alert' => ['title' => 'Goal!', 'body' => '2 - 1']]);
IAlert::endLiveActivity($channel->id(), ['home' => 2, 'away' => 1]);
```

## Errors

Every failed call throws `IAlert\Laravel\Exceptions\IAlertException`:

```php
try {
    IAlert::send($message);
} catch (IAlertException $e) {
    $e->errorCode;          // "quota_exceeded", "validation_failed", "connection_failed", ...
    $e->errors;             // messages per field
    $e->isRetryable();      // no connection, rate limited or a server error
}
```

Connection errors, rate limits and server errors were already retried twice (`IALERT_RETRIES`) before you see them. Sign-in requests and live updates are never repeated by themselves.

## Test your code

```php
$ialert = IAlert::fake();

$user->notify(new OrderShipped($order));

$ialert->assertSentTo($user->id);
$ialert->assertSent(fn (array $message) => $message['title'] === 'Order shipped');
$ialert->assertNothingSent();
```

## Security

- The secret key can message all of your users. Keep it on the server; `webConfig()` refuses to print it.
- Report a vulnerability to support@ialert.ir, not in a public issue.

## Development

```bash
composer install
composer test
composer analyse
composer format
```

Publishing a release: see [RELEASING.md](RELEASING.md).

## License

Apache License 2.0. See [LICENSE](LICENSE) and [NOTICE](NOTICE).
