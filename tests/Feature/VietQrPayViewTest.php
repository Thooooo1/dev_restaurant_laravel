<?php

namespace Tests\Feature;

use App\Models\Floor;
use App\Models\Order;
use App\Models\Orderdetail;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VietQrPayViewTest extends TestCase
{
    use DatabaseTransactions;

    protected function createCustomerOrder(): array
    {
        $customer = User::create([
            'username' => 'vietqr_user_' . uniqid(),
            'fullname' => 'Khách VietQR',
            'password' => Hash::make('123456'),
            'phone' => '0987777777',
            'roles' => 'customer',
            'status' => 1,
        ]);

        $order = Order::create([
            'user_id' => $customer->id,
            'name' => $customer->fullname,
            'address' => 'Phúc Thọ, Hà Nội',
            'phone' => $customer->phone,
            'total_price' => 1294000,
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => 0,
            'created_by' => $customer->id,
        ]);

        return [$customer, $order];
    }

    public function test_vietqr_pay_renders_editorial_layout_and_state_blocks(): void
    {
        [$customer, $order] = $this->createCustomerOrder();

        $response = $this->actingAs($customer)
            ->get(route('site.vietqr.pay', $order->id));

        $response->assertStatus(200);
        $response->assertSee('Thanh toán đơn hàng');
        $response->assertSee('Quét mã thanh toán');
        $response->assertSee('Thông tin đơn hàng');
        $response->assertSee('Số tiền cần thanh toán');
        $response->assertSee('1.294.000₫');
        $response->assertSee('DH' . $order->id);
        $response->assertSee('max-w-5xl');
        $response->assertSee('w-[260px] h-[260px]');
        $response->assertSee('id="qrPendingState"', false);
        $response->assertSee('id="qrSuccessState"', false);
        $response->assertSee('id="qrExpiredState"', false);
        $response->assertSee('id="vietqrCountdown"', false);
        $response->assertDontSee('id="paymentSuccessOverlay"', false);
    }

    public function test_vietqr_pay_in_production_mode_renders_no_test_button_or_simulate_js_and_blocks_api(): void
    {
        Config::set('payment.mode', 'production');
        [$customer, $order] = $this->createCustomerOrder();

        $response = $this->actingAs($customer)
            ->get(route('site.vietqr.pay', $order->id));

        $response->assertStatus(200);
        $response->assertDontSee('btnSimulatePayment', false);
        $response->assertDontSee('Xác nhận đã thanh toán (Chế độ Test)');
        $response->assertDontSee('triggerSimulatePayment', false);
        $response->assertDontSee('simulate-webhook', false);

        $apiResponse = $this->actingAs($customer)->postJson(route('api.payment.simulate-webhook'), [
            'order_id' => $order->id,
            'amount' => 1294000,
        ]);
        $apiResponse->assertStatus(404);
    }

    public function test_vietqr_pay_in_production_app_env_blocks_demo_simulator_even_if_payment_mode_is_demo(): void
    {
        Config::set('payment.mode', 'demo');
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            [$customer, $order] = $this->createCustomerOrder();

            $response = $this->actingAs($customer)
                ->get(route('site.vietqr.pay', $order->id));

            $response->assertStatus(200);
            $response->assertDontSee('btnSimulatePayment', false);
            $response->assertDontSee('triggerSimulatePayment', false);
            $response->assertDontSee('simulate-webhook', false);

            $apiResponse = $this->actingAs($customer)->postJson(route('api.payment.simulate-webhook'), [
                'order_id' => $order->id,
                'amount' => 1294000,
            ]);
            $apiResponse->assertStatus(404);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_vietqr_pay_in_demo_mode_has_manual_button_only_without_auto_timer_and_enforces_owner_auth(): void
    {
        Config::set('payment.mode', 'demo');
        [$customer, $order] = $this->createCustomerOrder();

        $otherCustomer = User::create([
            'username' => 'other_cust_' . uniqid(),
            'fullname' => 'Khách Khác',
            'password' => Hash::make('123456'),
            'phone' => '0986666666',
            'roles' => 'customer',
            'status' => 1,
        ]);

        // Khách vãng lai (chưa đăng nhập, chưa có session) hoặc khách khác không được phép gọi API simulate-webhook
        $this->postJson(route('api.payment.simulate-webhook'), [
            'order_id' => $order->id,
            'amount' => 1294000,
        ])->assertStatus(403);

        $this->actingAs($otherCustomer)->postJson(route('api.payment.simulate-webhook'), [
            'order_id' => $order->id,
            'amount' => 1294000,
        ])->assertStatus(403);

        $order->refresh();
        $this->assertEquals(Order::PAYMENT_PENDING, $order->payment_status);

        // Giao diện demo có nút Test thủ công, không có timer 3 giây tự động xác nhận
        $viewResponse = $this->actingAs($customer)
            ->get(route('site.vietqr.pay', $order->id));
        $viewResponse->assertStatus(200);
        $viewResponse->assertSee('id="btnSimulatePayment"', false);
        $viewResponse->assertSee('window.triggerSimulatePayment', false);
        $viewResponse->assertDontSee('if (isDemoMode)', false);

        // Chính chủ đơn hàng được phép giả lập trong môi trường kiểm thử
        $this->actingAs($customer)->postJson(route('api.payment.simulate-webhook'), [
            'order_id' => $order->id,
            'amount' => 1294000,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $order->refresh();
        $this->assertEquals(Order::PAYMENT_PAID, $order->payment_status);
    }

    public function test_table_payment_qr_does_not_auto_simulate_payment_after_three_seconds(): void
    {
        Config::set('payment.mode', 'demo');

        $floor = Floor::firstOrCreate(['id' => 91], [
            'name' => 'Tầng Test QR',
            'status' => 1,
        ]);

        $table = Table::create([
            'floor_id' => $floor->id,
            'name' => 'Bàn QR Test',
            'status' => 1,
            'seats' => 4,
            'visit_token' => 'visit_' . uniqid(),
            'visit_started_at' => now(),
        ]);

        $order = Order::create([
            'user_id' => 1,
            'table_id' => $table->id,
            'name' => 'Khách Bàn QR',
            'address' => 'Tại bàn',
            'phone' => '0985555555',
            'total_price' => 300000,
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => 1,
            'created_by' => 1,
        ]);

        $product = Product::first();
        Orderdetail::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'price' => 300000,
            'qty' => 1,
            'amount' => 300000,
            'status' => 1,
        ]);

        $response = $this->withSession([
            'table_id' => $table->id,
            'table_name' => $table->name,
            'is_table_order' => true,
            'dining_mode' => 'dine_in',
            'table_verified_' . $table->id => true,
            'table_visit_token_' . $table->id => $table->visit_token,
        ])->get(route('site.table.payment.qr', $table->id));

        $response->assertStatus(200);
        $response->assertDontSee('simulate-webhook', false);
    }

    public function test_vietqr_server_expiry_does_not_reset_on_reload_and_expired_renew_prevents_duplicate_payment(): void
    {
        [$customer, $order] = $this->createCustomerOrder();
        $cacheKey = 'vietqr_expires_at_' . $order->id;

        // 1. Giả lập phiên còn 75 giây phía server -> tải lại trang phải hiển thị 01:15, tuyệt đối không reset về 03:00
        \Illuminate\Support\Facades\Cache::put($cacheKey, time() + 75, now()->addHours(24));

        $resReload = $this->actingAs($customer)->get(route('site.vietqr.pay', $order->id));
        $resReload->assertStatus(200);
        $resReload->assertDontSee('03:00');
        $this->assertLessThanOrEqual(75, (int) \Illuminate\Support\Facades\Cache::get($cacheKey) - time());

        // 2. Giả lập phiên đã hết hạn phía server -> tải lại trang vẫn giữ trạng thái hết hạn
        \Illuminate\Support\Facades\Cache::put($cacheKey, time() - 5, now()->addHours(24));

        $resExpired = $this->actingAs($customer)->get(route('site.vietqr.pay', $order->id));
        $resExpired->assertStatus(200);
        $resExpired->assertSee('Phiên thanh toán QR đã hết hạn');
        $resExpired->assertSee('id="qrPendingState" class="hidden', false);

        // 3. Gia hạn lại trên cùng đơn hàng khi vẫn chưa thanh toán -> cấp lại ~180s cho cùng order ID
        $renewRes = $this->actingAs($customer)->postJson(route('site.vietqr.renew', $order->id));
        $renewRes->assertStatus(200)->assertJson([
            'success' => true,
            'already_paid' => false,
            'remaining_seconds' => 180,
        ]);

        // 4. Khi đơn đã thanh toán -> trang VietQR hiển thị màn hình Thành công 2 khối cân đối, không có mã QR/đếm ngược
        $order->payment_status = Order::PAYMENT_PAID;
        $order->paid_at = now();
        $order->status = \App\Enums\OrderStatus::PROCESSING;
        $order->save();

        $paidRenew = $this->actingAs($customer)->postJson(route('site.vietqr.renew', $order->id));
        $paidRenew->assertStatus(200)->assertJson([
            'success' => true,
            'already_paid' => true,
        ]);

        $resSuccess = $this->actingAs($customer)->get(route('site.vietqr.pay', $order->id));
        $resSuccess->assertStatus(200);
        $resSuccess->assertSee('Thanh toán thành công');
        $resSuccess->assertSee('Thông tin giao dịch');
        $resSuccess->assertSee('Thông tin đơn hàng');
        $resSuccess->assertSee('Đã thanh toán');
        $resSuccess->assertSee('Trạng thái xử lý đơn hàng');
        $resSuccess->assertSee('Đang chuẩn bị món');
        $resSuccess->assertSee('Theo dõi đơn hàng');
        $resSuccess->assertSee('Về trang chủ');
        $resSuccess->assertDontSee('THEO DÕI ĐƠN HÀNG');
        $resSuccess->assertDontSee('Chờ nhà hàng xác nhận & chuẩn bị món');
        $resSuccess->assertDontSee('Giao dịch của quý khách đã được hệ thống xác nhận thành công.');
        $resSuccess->assertDontSee('id="vietqrImage"', false);
        $resSuccess->assertDontSee('id="vietqrCountdown"', false);
        $resSuccess->assertDontSee('Quét mã thanh toán');

        // 5. Khi đơn tiến triển sang Đang giao hàng -> tải lại trang VietQR cũng phải đồng bộ đúng trạng thái thực tế
        $order->delivery_status = Order::DELIVERY_DELIVERING;
        $order->save();
        $resDelivering = $this->actingAs($customer)->get(route('site.vietqr.pay', $order->id));
        $resDelivering->assertStatus(200);
        $resDelivering->assertSee('Đang giao hàng');
    }

    public function test_cancelled_order_cannot_open_vietqr_or_resurrect_via_webhook(): void
    {
        Config::set('payment.mode', 'demo');
        [$customer, $order] = $this->createCustomerOrder();
        $order->status = \App\Enums\OrderStatus::CANCELLED;
        $order->save();

        $this->actingAs($customer)
            ->get(route('site.vietqr.pay', $order->id))
            ->assertRedirect(route('site.orders.detail', $order->id));

        $this->actingAs($customer)
            ->postJson(route('site.vietqr.renew', $order->id))
            ->assertStatus(422);

        $this->postJson(route('api.payment.webhook'), [
            'amount' => 1294000,
            'content' => 'DH' . $order->id,
            'referenceCode' => 'CANCELLED_' . uniqid(),
        ])->assertStatus(400);

        $this->assertEquals(\App\Enums\OrderStatus::CANCELLED, (int)$order->fresh()->status);
        $this->assertEquals(Order::PAYMENT_PENDING, $order->fresh()->payment_status);
    }
}
