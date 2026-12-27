<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Livewire\LobbyPage;
use App\Livewire\RegisterPage;
use App\Models\User;
use App\Support\ChatHistory;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class ReliabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_read_does_not_replace_a_concurrent_write(): void
    {
        $history = app(ChatHistory::class);
        $history->push(['message' => 'A']);
        $once = true;
        Event::listen(CacheHit::class, function ($event) use (&$once, $history) {
            if ($once && $event->key === 'chat:lobby:history:v2') {
                $once = false;
                $history->push(['message' => 'B']);
            }
        });

        $this->assertSame([['message' => 'A']], $history->recent());
        $this->assertSame(['A', 'B'], array_column($history->recent(), 'message'));
    }

    public function test_history_cannot_be_written_without_a_lock(): void
    {
        $history = app(ChatHistory::class);
        $history->push(['message' => 'first']);
        $lock = Cache::lock('chat:lobby:history:v2:lock', 10);
        $this->assertTrue($lock->get());
        try {
            $history->push(['message' => 'locked']);
        } finally {
            $lock->release();
        }
        $this->assertSame([['message' => 'first']], $history->recent());
    }

    public function test_history_limit_keeps_the_latest_entries_in_order(): void
    {
        config(['chat.history_limit' => 2]);
        $history = app(ChatHistory::class);
        foreach (['a', 'b', 'c'] as $message) {
            $history->push(compact('message'));
        }
        $this->assertSame(['b', 'c'], array_column($history->recent(), 'message'));
        $this->assertSame([['message' => 'c']], $history->recent(1));
    }

    public function test_invisible_name_does_not_create_guest(): void
    {
        $component = Livewire::test(RegisterPage::class)->set('display_name', "\u{200c}\u{200d}\u{200c}");
        $this->travel(2)->seconds();
        $component->call('submit')->assertHasErrors(['display_name']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_invisible_message_is_rejected_without_broadcasting(): void
    {
        Event::fake([ChatMessageSent::class]);
        Livewire::actingAs(User::factory()->create())->test(LobbyPage::class)
            ->call('sendFromForm', "\u{200c}\u{200d}")
            ->assertReturned(['error' => 'پیام خالی است.']);
        Event::assertNotDispatched(ChatMessageSent::class);
    }

    public function test_network_message_limit_can_be_lower_than_identity_limit(): void
    {
        Event::fake([ChatMessageSent::class]);
        config(['chat.message_network_attempts' => 1, 'chat.message_user_attempts' => 8]);
        Livewire::actingAs(User::factory()->create())->test(LobbyPage::class)
            ->call('sendMessage', 'one')->assertHasNoErrors()
            ->call('sendMessage', 'two')->assertHasErrors(['message']);
        Event::assertDispatchedTimes(ChatMessageSent::class, 1);
    }

    public function test_readiness_is_stateless_and_public_limit_is_separate(): void
    {
        config(['health.details_token' => 'test-only']);
        for ($count = 0; $count < 30; $count++) {
            $this->getJson('/ready')->assertOk()->assertHeaderMissing('Set-Cookie');
        }
        $this->getJson('/ready')->assertStatus(429);
        $this->withToken('test-only')->getJson('/ready/details')->assertOk();
    }

    public function test_monitor_returns_unavailable_if_its_rate_limiter_is_down(): void
    {
        RateLimiter::shouldReceive('hit')->once()->andThrow(new \RuntimeException('cache unavailable'));
        $this->getJson('/ready')->assertStatus(503)->assertExactJson(['ok' => false]);
    }

    public function test_other_workers_do_not_mask_stopped_broadcasts_worker(): void
    {
        config(['queue.default' => 'database', 'health.check_worker' => true]);
        event(new Looping('database', 'default'));
        event(new Looping('redis', 'broadcasts'));
        $this->getJson('/ready')->assertStatus(503);
        event(new Looping('database', 'broadcasts,default'));
        $this->getJson('/ready')->assertOk();
        $this->travel(181)->seconds();
        $this->getJson('/ready')->assertStatus(503);
    }

    public function test_reverb_rate_limit_values_are_integers(): void
    {
        $configuration = config('reverb.apps.apps.0.rate_limiting');
        $this->assertIsInt($configuration['max_attempts']);
        $this->assertIsInt($configuration['decay_seconds']);
        $this->assertGreaterThan(0, $configuration['decay_seconds']);
    }
}
