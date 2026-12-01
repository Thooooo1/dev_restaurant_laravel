<?php

namespace Tests\Feature;

use App\Models\Floor;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ServiceCallVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    protected Table $table;
    protected User $customer;
    protected Order $deliveryOrder;

    protected function setUp(): void
    {
        parent::setUp();

        $floor = Floor::firstOrCreate(['id' => 92], [
            'name' => 'Tầng Test Service Call',
            'status' => 1,
        ]);

        $this->table = Table::create([
            'floor_id' => $floor->id,
            'name' => 'Bàn SC 92',
            'status' => 1,
            'seats' => 4,
        ]);
        $this->table->startNewVisit();

        $this->customer = User::create([
            'username' => 'sc_customer_' . uniqid(),
            'fullname' => 'Khách Service Call',
            'password' => Hash::make('123456'),
            'phone' => '0984444444',
            'roles' => 'customer',
            'status' => 1,
        ]);

        $this->deliveryOrder = Order::create([
            'user_id' => $this->customer->id,
            'name' => $this->customer->fullname,
            'address' => 'Phúc Thọ, Hà Nội',
            'phone' => $this->customer->phone,
            'total_price' => 250000,
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => 0,
            'created_by' => $this->customer->id,
        ]);
    }

    public function test_service_call_button_hidden_on_home_booking_delivery_cart_checkout_and_vietqr(): void
    {
        // Ngay cả khi khách đang có session bàn hợp lệ trước đó, các trang Home / Đặt bàn / Đặt hàng giao tận nơi / VietQR giao hàng phải ẩn nút gọi phục vụ
        $dineInSession = [
            'table_id' => $this->table->id,
            'table_name' => $this->table->name,
            'is_table_order' => true,
            'dining_mode' => 'dine_in',
            'table_verified_' . $this->table->id => true,
            'table_visit_token_' . $this->table->id => $this->table->visit_token,
        ];

        $this->actingAs($this->customer)->withSession($dineInSession)
            ->get(route('site.home'))
            ->assertStatus(200)
            ->assertDontSee('id="serviceCallFloatingWidget"', false);

        $this->actingAs($this->customer)->withSession($dineInSession)
            ->get(route('site.booking'))
            ->assertStatus(200)
            ->assertDontSee('id="serviceCallFloatingWidget"', false);

        $this->actingAs($this->customer)->withSession($dineInSession)
            ->get(route('site.vietqr.pay', $this->deliveryOrder->id))
            ->assertStatus(200)
            ->assertDontSee('id="serviceCallFloatingWidget"', false);

        $this->actingAs($this->customer)->withSession([
            'dining_mode' => 'delivery',
            'is_table_order' => false,
            'table_id' => $this->table->id,
            'table_verified_' . $this->table->id => true,
            'table_visit_token_' . $this->table->id => $this->table->visit_token,
        ])->get(route('site.cart'))
            ->assertStatus(200)
            ->assertDontSee('id="serviceCallFloatingWidget"', false);

        // Chưa quét bàn: giỏ hàng / thực đơn cũng không hiển thị nút gọi phục vụ
        $this->actingAs($this->customer)->get(route('site.product'))
            ->assertStatus(200)
            ->assertDontSee('id="serviceCallFloatingWidget"', false);
    }

    public function test_service_call_button_visible_with_verified_dine_in_session_and_hidden_plus_blocked_after_close_visit(): void
    {
        $visitToken = $this->table->visit_token;

        // Khách quét QR và truy cập thực đơn -> phải thấy nút gọi phục vụ
        $scanResponse = $this->get(route('site.table.scan', [
            'id' => $this->table->id,
            'token' => $this->table->getQrToken(),
        ]));
        $scanResponse->assertStatus(200);
        $scanResponse->assertSee('id="serviceCallFloatingWidget"', false);

        $menuResponse = $this->withSession([
            'table_id' => $this->table->id,
            'table_name' => $this->table->name,
            'is_table_order' => true,
            'dining_mode' => 'dine_in',
            'table_verified_' . $this->table->id => true,
            'table_visit_token_' . $this->table->id => $visitToken,
        ])->get(route('site.product'));
        $menuResponse->assertStatus(200);
        $menuResponse->assertSee('id="serviceCallFloatingWidget"', false);

        // Khi kết thúc phiên bàn (closeVisit xóa visit_token trên DB), khách không còn thấy nút và API /api/call-waiter trả 403
        $this->table->closeVisit();
        $this->table->refresh();

        $expiredMenuResponse = $this->withSession([
            'table_id' => $this->table->id,
            'table_name' => $this->table->name,
            'is_table_order' => true,
            'dining_mode' => 'dine_in',
            'table_verified_' . $this->table->id => true,
            'table_visit_token_' . $this->table->id => $visitToken,
        ])->get(route('site.product'));
        $expiredMenuResponse->assertStatus(200);
        $expiredMenuResponse->assertDontSee('id="serviceCallFloatingWidget"', false);

        $apiResponse = $this->withSession([
            'table_id' => $this->table->id,
            'table_verified_' . $this->table->id => true,
            'table_visit_token_' . $this->table->id => $visitToken,
        ])->postJson(route('site.service-call.store'), [
            'table_id' => $this->table->id,
            'call_type' => 'call_waiter',
            'note' => 'Xin thêm đá',
        ]);
        $apiResponse->assertStatus(403);
    }
}
