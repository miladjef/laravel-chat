<?php

namespace App\Livewire;

use App\Events\ChatMessageSent;
use App\Models\User;
use App\Support\AnonymousClient;
use App\Support\ChatHistory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تالار گفت‌وگوی اوکیو')]
class LobbyPage extends Component
{
    #[Computed]
    public function systemMessages(): array
    {
        return [
            'سلااام 👋',
            'به تالار گفت‌وگوی اوکیو خوش اومدید 🔥',
            'در این محیط با شناسه موقت گفت‌وگو می‌کنیم 🍃',
            'برای حفظ امنیت و حریم خصوصی، اطلاعات حساس و شخصی خودت یا دیگران را منتشر نکن ❤️',
            'برای تغییر تم شخصی، «دارک» یا «لایت» را ارسال کن 🌚',
        ];
    }

    public function recentMessages(): array
    {
        abort_unless(auth()->check(), 401);

        return app(ChatHistory::class)->recent();
    }

    public function syncHistory(): array
    {
        $this->skipRender();

        return $this->recentMessages();
    }

    public function sendFromForm(string $message): array
    {
        try {
            return $this->sendMessage($message);
        } catch (ValidationException $exception) {
            return ['error' => $exception->errors()['message'][0] ?? 'ارسال پیام انجام نشد.'];
        }
    }

    public function heartbeat(): void
    {
        $this->skipRender();

        /** @var User|null $user */
        $user = auth()->user();
        abort_unless($user !== null, 401);

        Cache::put(
            'chat:presence:'.$user->uuid,
            now()->getTimestamp(),
            now()->addSeconds(max(60, (int) config('chat.heartbeat_seconds', 180) * 3)),
        );

        if (! $user->last_seen_at || $user->last_seen_at->lt(now()->subMinutes(2))) {
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
    }

    public function sendMessage(string $message): array
    {
        $this->skipRender();

        /** @var User|null $user */
        $user = auth()->user();
        abort_unless($user !== null, 401);

        $message = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $message) ?? '');

        if (! preg_match('/[^\p{Z}\p{C}\p{M}\s]/u', $message)) {
            throw ValidationException::withMessages(['message' => 'پیام خالی است.']);
        }

        $userKey = 'chat-message:user:'.$user->id;
        $networkKey = 'chat-message:network:'.AnonymousClient::networkFingerprint();
        $userAttempts = max(1, (int) config('chat.message_user_attempts', 8));
        $networkAttempts = max(1, (int) config('chat.message_network_attempts', 100));
        $decaySeconds = max(1, (int) config('chat.message_decay_seconds', 10));

        if (RateLimiter::tooManyAttempts($userKey, $userAttempts) || RateLimiter::tooManyAttempts($networkKey, $networkAttempts)) {
            throw ValidationException::withMessages([
                'message' => 'تعداد پیام‌ها زیاد است. چند ثانیه بعد دوباره ارسال کن.',
            ]);
        }

        validator(
            ['message' => $message],
            ['message' => ['required', 'string', 'max:500']],
            [
                'message.required' => 'پیام خالی است.',
                'message.max' => 'حداکثر طول پیام ۵۰۰ نویسه است.',
            ]
        )->validate();

        RateLimiter::hit($userKey, $decaySeconds);
        RateLimiter::hit($networkKey, $decaySeconds);

        $event = ChatMessageSent::fromUser($user, $message);
        $payload = $event->broadcastWith();

        event($event);
        app(ChatHistory::class)->push($payload);
        $this->heartbeat();

        return $payload;
    }
}
