<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VietQrPayViewTest extends TestCase
{
    public function test_vietqr_pay_renders_editorial_layout_and_state_blocks(): void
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
}
