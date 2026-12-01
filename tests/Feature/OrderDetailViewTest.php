<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Floor;
use App\Models\Order;
use App\Models\Orderdetail;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrderDetailViewTest extends TestCase
{
    use DatabaseTransactions;

    protected function createCustomerAndProduct(): array
    {
        $customer = User::create([
            'username' => 'cust_detail_' . uniqid(),
            'fullname' => 'Khách Hàng 1',
            'password' => Hash::make('123456'),
            'phone' => '0983333333',
            'roles' => 'customer',
            'status' => 1,
        ]);

        $product = Product::create([
            'category_id' => 1,
            'brand_id' => 1,
            'name' => 'Lẩu thái test ' . uniqid(),
            'slug' => 'lau-thai-test-' . uniqid(),
            'price_buy' => 369000,
            'price_sale' => 369000,
            'qty' => 20,
            'content' => 'Mô tả test',
            'description' => 'Mô tả ngắn',
            'status' => 1,
            'created_by' => $customer->id,
        ]);

        return [$customer, $product];
    }

    public function test_unpaid_vietqr_delivery_order_renders_payment_first_ui_without_shipper_or_kitchen_lies(): void
    {
        [$customer, $product] = $this->createCustomerAndProduct();

        $order = Order::create([
            'user_id' => $customer->id,
            'name' => $customer->fullname,
            'phone' => $customer->phone,
            'address' => 'Phúc Thọ, Hà Nội',
            'payment_method' => 'VietQR',
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => OrderStatus::PENDING,
            'delivery_status' => Order::DELIVERY_WAITING,
            'orderStyle' => Order::STYLE_DELIVERY,
            'channel' => Order::CHANNEL_DELIVERY,
            'total_price' => 738000,
            'created_by' => $customer->id,
        ]);

        Orderdetail::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'qty' => 2,
            'price' => 369000,
            'discount' => 0,
            'amount' => 738000,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($customer)->get(route('site.orders.detail', $order->id));
        $response->assertStatus(200);

        $response->assertSee('Chi tiết đơn hàng');
        $response->assertDontSee('Đơn Hàng #ORD-' . $order->id);
        $response->assertSee('#ORD-' . $order->id);
        $response->assertSee('Chờ thanh toán');
        $response->assertSee('Địa chỉ giao hàng');
        $response->assertDontSee('Địa chỉ giao / Bàn phục vụ');
        $response->assertSee('Đơn hàng đang chờ thanh toán');
        $response->assertSee('TIẾP TỤC THANH TOÁN');
        $response->assertSee(route('site.vietqr.pay', $order->id), false);
        $response->assertSee('Tạm tính món ăn');
        $response->assertSee('Phí giao hàng');
        $response->assertSee('Miễn phí');
        $response->assertSee('738.000₫');
        $response->assertSee('Hủy đơn hàng');

        $response->assertDontSee('Chờ phân công shipper');
        $response->assertDontSee('Shipper nhận hàng');
        $response->assertDontSee('Đã tiếp nhận');
        $response->assertDontSee('Chờ bếp chuẩn bị');

        $this->assertStringNotContainsString('shipper', mb_strtolower($response->getContent()));
    }

    public function test_cod_delivery_order_displays_progress_stages_and_vietnamese_delivery_staff_labels(): void
    {
        [$customer, $product] = $this->createCustomerAndProduct();

        $order = Order::create([
            'user_id' => $customer->id,
            'name' => $customer->fullname,
            'phone' => $customer->phone,
            'address' => 'Số 10 Phố Huế, Hà Nội',
            'payment_method' => 'COD',
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => OrderStatus::PENDING,
            'delivery_status' => Order::DELIVERY_WAITING,
            'orderStyle' => Order::STYLE_DELIVERY,
            'channel' => Order::CHANNEL_DELIVERY,
            'total_price' => 394000, // 369k + 25k shipping
            'created_by' => $customer->id,
        ]);

        Orderdetail::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'qty' => 1,
            'price' => 369000,
            'discount' => 0,
            'amount' => 369000,
            'status' => 'pending',
        ]);

        // 1. COD mới đặt -> Chờ xác nhận, hiển thị phí giao hàng 25.000₫, không hiện nút Tiếp tục thanh toán
        $resPending = $this->actingAs($customer)->get(route('site.orders.detail', $order->id));
        $resPending->assertStatus(200);
        $resPending->assertSee('Chờ xác nhận');
        $resPending->assertSee('25.000₫');
        $resPending->assertSee('394.000₫');
        $resPending->assertDontSee('TIẾP TỤC THANH TOÁN');
        $resPending->assertSee('Hủy đơn hàng');

        // 2. Nhân viên giao hàng nhận món -> Đã nhận hàng + Nhân viên giao hàng
        $order->update([
            'status' => OrderStatus::PROCESSING,
            'delivery_status' => Order::DELIVERY_PICKED_UP,
            'shipper_name' => 'Nguyễn Văn Giao',
            'shipper_phone' => '0912345678',
        ]);

        $resPickedUp = $this->actingAs($customer)->get(route('site.orders.detail', $order->id));
        $resPickedUp->assertStatus(200);
        $resPickedUp->assertSee('Đã nhận hàng');
        $resPickedUp->assertSee('Nhân viên giao hàng');
        $resPickedUp->assertSee('Nguyễn Văn Giao');
        $resPickedUp->assertSee('Gọi nhân viên giao');
        $resPickedUp->assertDontSee('Hủy đơn hàng');
        $this->assertStringNotContainsString('shipper', mb_strtolower($resPickedUp->getContent()));

        // 3. Hoàn tất -> Giao hàng thành công + Đặt lại món
        $order->update([
            'status' => OrderStatus::COMPLETED,
            'delivery_status' => Order::DELIVERY_DELIVERED,
            'payment_status' => Order::PAYMENT_PAID,
        ]);

        $resDone = $this->actingAs($customer)->get(route('site.orders.detail', $order->id));
        $resDone->assertStatus(200);
        $resDone->assertSee('Giao hàng thành công');
        $resDone->assertSee('Đặt lại món');
        $resDone->assertDontSee('Hủy đơn hàng');
    }

    public function test_paid_order_cannot_be_cancelled_directly_by_customer_and_unpaid_vietqr_cannot_dispatch(): void
    {
        [$customer, $product] = $this->createCustomerAndProduct();
        $initialQty = $product->qty;

        $admin = User::where('roles', 'admin')->first() ?? User::create([
            'username' => 'admin_guard_' . uniqid(),
            'fullname' => 'Admin Guard',
            'password' => Hash::make('123456'),
            'phone' => '0900000111',
            'roles' => 'admin',
            'admin_lever' => 1,
            'status' => 1,
        ]);

        // Unpaid VietQR order cannot be processed/dispatched by admin
        $unpaidOrder = Order::create([
            'user_id' => $customer->id,
            'name' => $customer->fullname,
            'phone' => $customer->phone,
            'address' => 'Phúc Thọ, Hà Nội',
            'payment_method' => 'VietQR',
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => OrderStatus::PENDING,
            'delivery_status' => Order::DELIVERY_WAITING,
            'orderStyle' => Order::STYLE_DELIVERY,
            'channel' => Order::CHANNEL_DELIVERY,
            'total_price' => 369000,
            'created_by' => $customer->id,
        ]);

        $this->actingAs($admin)->postJson(route('admin.order.update', $unpaidOrder->id), [
            'status' => OrderStatus::PROCESSING,
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson(route('admin.order.updateDelivery', $unpaidOrder->id), [
            'delivery_status' => Order::DELIVERY_PICKED_UP,
            'shipper_name' => 'Nhân viên A',
            'shipper_phone' => '0911111111',
        ])->assertStatus(422);

        // Paid order cannot be cancelled directly via frontend route (even if status = 0)
        $paidPendingOrder = Order::create([
            'user_id' => $customer->id,
            'name' => $customer->fullname,
            'phone' => $customer->phone,
            'address' => 'Phúc Thọ, Hà Nội',
            'payment_method' => 'VietQR',
            'payment_status' => Order::PAYMENT_PAID,
            'paid_at' => now(),
            'status' => OrderStatus::PENDING,
            'delivery_status' => Order::DELIVERY_WAITING,
            'orderStyle' => Order::STYLE_DELIVERY,
            'channel' => Order::CHANNEL_DELIVERY,
            'total_price' => 369000,
            'created_by' => $customer->id,
        ]);

        Orderdetail::create([
            'order_id' => $paidPendingOrder->id,
            'product_id' => $product->id,
            'qty' => 1,
            'price' => 369000,
            'discount' => 0,
            'amount' => 369000,
            'status' => 'pending',
        ]);

        $cancelRes = $this->actingAs($customer)->postJson(route('site.orders.cancel', $paidPendingOrder->id), [
            'reasons' => ['Đổi ý'],
        ]);
        $cancelRes->assertStatus(422);
        $this->assertEquals(OrderStatus::PENDING, (int)$paidPendingOrder->fresh()->status);
        $this->assertEquals($initialQty, $product->fresh()->qty);

        // Visiting continue-payment on an already-paid VietQR order shows Success confirmation (no QR/countdown)
        $payRes = $this->actingAs($customer)->get(route('site.vietqr.pay', $paidPendingOrder->id));
        $payRes->assertStatus(200);
        $payRes->assertSee('Thanh toán thành công!');
        $payRes->assertSee('Đã thanh toán');
        $payRes->assertSee('THEO DÕI ĐƠN HÀNG');
        $payRes->assertDontSee('id="vietqrImage"', false);
        $payRes->assertDontSee('id="vietqrCountdown"', false);
    }

    public function test_dine_in_order_renders_table_context_without_delivery_sections(): void
    {
        [$customer, $product] = $this->createCustomerAndProduct();

        $floor = Floor::firstOrCreate(['id' => 95], ['name' => 'Tầng 2 Test', 'status' => 1]);
        $table = Table::create([
            'floor_id' => $floor->id,
            'name' => 'Bàn 14',
            'status' => 1,
            'seats' => 4,
        ]);

        $dineInOrder = Order::create([
            'user_id' => $customer->id,
            'table_id' => $table->id,
            'name' => $customer->fullname,
            'phone' => $customer->phone,
            'address' => 'Tại quán',
            'payment_method' => 'TaiBan',
            'payment_status' => Order::PAYMENT_PENDING,
            'status' => OrderStatus::PROCESSING,
            'channel' => Order::CHANNEL_DINE_IN,
            'total_price' => 664200, // 738.000 - 10% (73.800)
            'created_by' => $customer->id,
        ]);

        Orderdetail::create([
            'order_id' => $dineInOrder->id,
            'product_id' => $product->id,
            'qty' => 2,
            'price' => 369000,
            'discount' => 0,
            'amount' => 738000,
            'status' => 'cooking',
        ]);

        $response = $this->actingAs($customer)->get(route('site.orders.detail', $dineInOrder->id));
        $response->assertStatus(200);
        $response->assertSee('Bàn phục vụ');
        $response->assertSee('Bàn 14');
        $response->assertSee('PHỤC VỤ TẠI BÀN');
        $response->assertSee('Gọi nhân viên phục vụ');
        $response->assertSee('Ưu đãi dùng bữa tại bàn (-10%)');
        $response->assertSee('73.800₫');
        $response->assertSee('664.200₫');
        $response->assertDontSee('Địa chỉ giao hàng');
        $response->assertDontSee('TIẾP TỤC THANH TOÁN');
        $response->assertDontSee('Phí giao hàng');
    }
}
