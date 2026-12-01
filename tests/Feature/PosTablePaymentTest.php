<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Floor;
use App\Models\Order;
use App\Models\Orderdetail;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\ServiceCall;
use App\Models\Table;
use App\Models\User;
use App\Services\TableOrderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PosTablePaymentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pos_payment_view_displays_unwrapped_currency_edit_label_provisional_print_and_qr_toggle(): void
    {
        $employee = User::where('roles', 'employee')->where('status', 1)->first() ?? User::create([
            'username' => 'emp_pos_' . uniqid(),
            'fullname' => 'Nhân Viên POS Test',
            'password' => Hash::make('123456'),
            'phone' => '0988000111',
            'roles' => 'employee',
            'status' => 1,
        ]);

        $floor = Floor::firstOrCreate(['id' => 96], ['name' => 'Tầng Hầm Test', 'status' => 1]);
        $table = Table::create([
            'floor_id' => $floor->id,
            'name' => 'Bàn 18 Test',
            'status' => 1,
            'seats' => 6,
            'visit_token' => 'visit_' . uniqid(),
            'visit_started_at' => now(),
        ]);

        $product = Product::create([
            'category_id' => 1,
            'brand_id' => 1,
            'name' => 'Lẩu thái POS ' . uniqid(),
            'slug' => 'lau-thai-pos-' . uniqid(),
            'price_buy' => 369000,
            'price_sale' => 369000,
            'qty' => 20,
            'content' => 'Mô tả',
            'description' => 'Mô tả ngắn',
            'status' => 1,
            'created_by' => $employee->id,
        ]);

        $order = Order::create([
            'user_id' => $employee->id,
            'table_id' => $table->id,
            'name' => 'Khách Văn B',
            'phone' => '0362395845',
            'address' => 'Tại quán',
            'payment_method' => 1, // Tiền mặt
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => OrderStatus::PENDING,
            'channel' => Order::CHANNEL_DINE_IN,
            'total_price' => 332100, // 369k - 10%
            'created_by' => $employee->id,
        ]);

        Orderdetail::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'price' => 369000,
            'qty' => 1,
            'discount' => 0,
            'amount' => 369000,
            'status' => 'pending',
        ]);

        $res = $this->actingAs($employee)->get(route('admin.table-order.payment', $table->id));
        $res->assertStatus(200);

        // Nhãn chuẩn & phân biệt phiếu tạm tính
        $res->assertSee('Sửa số lượng');
        $res->assertDontSee('>Sửa SL<', false);
        $res->assertSee('In phiếu tạm tính');
        $res->assertSee('Chờ thanh toán');

        // Số tiền + ký hiệu không xuống dòng (tabular-nums whitespace-nowrap) & ưu đãi 10%
        $res->assertSee('369.000₫');
        $res->assertSee('-36.900₫');
        $res->assertSee('332.100₫');
        $res->assertSee('whitespace-nowrap');

        // Với Tiền mặt (method=1), nút Mở mã QR bị ẩn bằng class hidden
        $res->assertSee('id="openVietQrModalBtn"', false);
        $res->assertSee('class="hidden h-10', false);
    }

    public function test_pos_process_payment_releases_table_closes_visit_prevents_duplicates_and_blocks_post_payment_edits(): void
    {
        $employee = User::where('roles', 'employee')->where('status', 1)->first() ?? User::create([
            'username' => 'emp_pos2_' . uniqid(),
            'fullname' => 'Nhân Viên POS 2',
            'password' => Hash::make('123456'),
            'phone' => '0988000222',
            'roles' => 'employee',
            'status' => 1,
        ]);

        $floor = Floor::firstOrCreate(['id' => 97], ['name' => 'Tầng 1 POS Test', 'status' => 1]);
        $table = Table::create([
            'floor_id' => $floor->id,
            'name' => 'Bàn 19 Test',
            'status' => 1,
            'seats' => 4,
            'visit_token' => 'active_visit_' . uniqid(),
            'visit_started_at' => now(),
        ]);

        $product = Product::create([
            'category_id' => 1,
            'brand_id' => 1,
            'name' => 'Bò nhúng dấm POS ' . uniqid(),
            'slug' => 'bo-pos-' . uniqid(),
            'price_buy' => 300000,
            'price_sale' => 300000,
            'qty' => 20,
            'content' => 'Mô tả',
            'description' => 'Mô tả ngắn',
            'status' => 1,
            'created_by' => $employee->id,
        ]);

        $order = TableOrderService::addItemsToTable($table->id, [
            ['product_id' => $product->id, 'qty' => 2],
        ]);
        $table->locked_order_id = $order->id;
        $table->save();

        $detail = Orderdetail::where('order_id', $order->id)->firstOrFail();

        $serviceCall = ServiceCall::create([
            'table_id' => $table->id,
            'order_id' => $order->id,
            'customer_name' => 'Khách bàn 19',
            'call_type' => 'bill',
            'call_type_label' => 'Gọi tính tiền',
            'note' => 'Xin thanh toán',
            'status' => ServiceCall::STATUS_PENDING,
        ]);

        // 1. Thanh toán lần đầu -> thành công, tính 10% (600k - 60k = 540k), giải phóng bàn & đóng phiên phục vụ
        $payRes = $this->actingAs($employee)->postJson(route('admin.table-order.processPayment'), [
            'order_id' => $order->id,
            'payment_method' => '1',
            'total_price' => 540000,
        ]);
        $payRes->assertStatus(200)->assertJson(['success' => true]);

        $order->refresh();
        $table->refresh();
        $serviceCall->refresh();

        $this->assertEquals(OrderStatus::COMPLETED, (int) $order->status);
        $this->assertEquals(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->revenue_recognized_at);
        $this->assertEquals(540000, (int) $order->total_price);

        $this->assertEquals(0, (int) $table->status);
        $this->assertNull($table->locked_order_id);
        $this->assertNull($table->visit_token);
        $this->assertEquals(ServiceCall::STATUS_COMPLETED, $serviceCall->status);
        $this->assertTrue(Order::revenueRecognized()->where('id', $order->id)->exists());
        $this->assertGreaterThan(0, PaymentTransaction::where('order_id', $order->id)->count());

        // 2. Chặn xác nhận thanh toán trùng lặp lần 2 -> 400
        $dupRes = $this->actingAs($employee)->postJson(route('admin.table-order.processPayment'), [
            'order_id' => $order->id,
            'payment_method' => '1',
            'total_price' => 540000,
        ]);
        $dupRes->assertStatus(400)->assertJson(['success' => false]);

        // 3. Chặn sửa số lượng & xóa món sau khi đã thanh toán
        $this->actingAs($employee)->postJson(route('admin.table-order.updateTableOrderQuantities'), [
            'order_id' => $order->id,
            'items' => [['id' => $detail->id, 'qty' => 5]],
        ])->assertStatus(422);

        $this->actingAs($employee)->postJson(route('admin.table-order.removeProductFromOrder'), [
            'order_detail_id' => $detail->id,
        ])->assertStatus(422);
    }
}
