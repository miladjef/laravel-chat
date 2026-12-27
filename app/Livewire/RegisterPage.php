<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\AnonymousClient;
use App\Support\DisplayNameNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('ورود به اوکیو چت')]
class RegisterPage extends Component
{
    #[Rule(['required', 'string', 'min:3', 'max:16'])]
    public string $display_name = '';

    public string $website = '';

    public function mount(): void
    {
        session()->put('guest_register_started_at', now()->getTimestamp());
    }

    public function submit(): void
    {
        if (auth()->check()) {
            $this->redirectRoute('lobby');

            return;
        }

        $this->validate();

        if ($this->website !== '') {
            throw ValidationException::withMessages([
                'display_name' => 'درخواست نامعتبر است.',
            ]);
        }

        $startedAt = (int) session()->get('guest_register_started_at', 0);
        if ($startedAt <= 0 || now()->getTimestamp() - $startedAt < 1) {
            throw ValidationException::withMessages([
                'display_name' => 'لطفاً دوباره تلاش کن.',
            ]);
        }

        $baseName = preg_replace('/\s+/u', ' ', trim($this->display_name)) ?: '';

        validator(
            ['display_name' => $baseName],
            ['display_name' => ['required', 'string', 'min:3', 'max:16', 'regex:/^[\p{Latin}\p{Arabic}\p{N}_\-\s\x{200C}\x{200D}]+$/u']],
            [
                'display_name.regex' => 'نام نمایشی فقط شامل حروف فارسی یا لاتین، عدد، فاصله، خط تیره و زیرخط باشد.',
            ]
        )->validate();

        $sessionKey = 'guest-register:session:'.AnonymousClient::sessionFingerprint();
        $networkKey = 'guest-register:network:'.AnonymousClient::networkFingerprint();
        $sessionAttempts = max(1, (int) config('chat.register_session_attempts', 3));
        $networkAttempts = max(1, (int) config('chat.register_network_attempts', 30));
        $decaySeconds = max(1, (int) config('chat.register_decay_seconds', 600));

        if (RateLimiter::tooManyAttempts($sessionKey, $sessionAttempts) || RateLimiter::tooManyAttempts($networkKey, $networkAttempts)) {
            throw ValidationException::withMessages([
                'display_name' => 'تعداد ورودهای جدید زیاد است. چند دقیقه بعد دوباره تلاش کن.',
            ]);
        }

        RateLimiter::hit($sessionKey, $decaySeconds);
        RateLimiter::hit($networkKey, $decaySeconds);

        $normalizedBase = DisplayNameNormalizer::normalize($baseName);
        if (! preg_match('/[\p{L}\p{N}]/u', $normalizedBase) || mb_strlen($normalizedBase) > 64) {
            throw ValidationException::withMessages([
                'display_name' => 'نام نمایشی باید دست‌کم یک حرف یا عدد داشته باشد.',
            ]);
        }

        $user = null;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $suffix = $attempt === 0 ? '' : ' '.random_int(1000, 9999);
            $maxBaseLength = 16 - mb_strlen($suffix);
            $displayName = mb_substr($baseName, 0, max(1, $maxBaseLength)).$suffix;
            $normalizedName = DisplayNameNormalizer::normalize($displayName);

            if (mb_strlen($normalizedName) > 64) {
                continue;
            }

            try {
                $user = User::create([
                    'uuid' => (string) Str::uuid(),
                    'display_name' => $displayName,
                    'normalized_name' => $normalizedName,
                    'last_seen_at' => now(),
                ]);
                break;
            } catch (UniqueConstraintViolationException) {
                // Retry a name collision. Other database errors must propagate.
                continue;
            }
        }

        if (! $user) {
            throw ValidationException::withMessages([
                'display_name' => 'ایجاد شناسه انجام نشد. دوباره تلاش کن.',
            ]);
        }

        auth()->login($user);
        session()->forget('guest_register_started_at');

        $this->redirectRoute('lobby');
    }
}
