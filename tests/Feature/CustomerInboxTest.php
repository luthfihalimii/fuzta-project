<?php

namespace Tests\Feature;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerToken;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Events\OrderStatusChanged;
use App\Modules\Ordering\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerInboxTest extends TestCase
{
    use RefreshDatabase;

    private function login(Customer $customer): void
    {
        $token = Str::random(32);
        CustomerToken::create(['customer_id' => $customer->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);
        $this->withToken($token);
    }

    public function test_inbox_is_private_and_replays_are_idempotent(): void
    {
        $this->getJson('/api/v1/me/notifications')->assertUnauthorized();
        $customer = Customer::factory()->create();
        $token = (string) Str::uuid();
        $order = Order::factory()->create(['customer_id' => $customer->id, 'public_token' => $token]);
        for ($i = 0; $i < 2; $i++) {
            event(new OrderStatusChanged($order, OrderStatus::Accepted, OrderStatus::Preparing));
        }
        $this->login($customer);
        $id = $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonCount(1, 'notifications')->assertJsonPath('unread', 1)->assertJsonPath('active.token', $token)->json('notifications.0.id');
        $this->getJson("/api/v1/me/orders/$token")->assertOk();
        $this->login(Customer::factory()->create());
        $this->patchJson("/api/v1/me/notifications/$id")->assertNotFound();
        $this->getJson("/api/v1/me/orders/$token")->assertNotFound();
        $this->getJson('/api/v1/me/notifications')->assertJsonPath('unread', 0);
        $this->login($customer);
        $this->patchJson("/api/v1/me/notifications/$id")->assertJsonPath('token', $token);
        $this->getJson('/api/v1/me/notifications')->assertJsonPath('unread', 0);
        $this->postJson('/api/v1/me/devices', ['platform' => 'android', 'token' => 'test-token'])->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertSuccessful();
        $this->assertDatabaseMissing('customer_devices', ['token' => 'test-token']);
    }

    public function test_private_channel_is_scoped(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test', 'broadcasting.connections.reverb.secret' => 'testing', 'broadcasting.connections.reverb.app_id' => 'test', 'broadcasting.connections.reverb.options.host' => 'localhost']);
        require base_path('routes/channels.php');
        $customer = Customer::factory()->create();
        $this->login($customer);
        $url = '/api/v1/me/broadcasting/auth';
        foreach (['private-pos.1', 'private-customer.0'] as $channel) {
            $this->postJson($url, ['socket_id' => '12.34', 'channel_name' => $channel])->assertForbidden();
        }
        $this->postJson($url, ['socket_id' => '12.34', 'channel_name' => 'private-customer.'.$customer->id])->assertOk()->assertJsonStructure(['auth']);
    }
}
