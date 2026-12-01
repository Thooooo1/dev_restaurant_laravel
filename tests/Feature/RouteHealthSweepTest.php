<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Post;
use App\Models\Product;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RouteHealthSweepTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_public_and_customer_routes_render_without_server_errors(): void
    {
        $customer = User::create([
            'username' => 'sweep_cust_' . uniqid(),
            'fullname' => 'Khách Sweep',
            'password' => Hash::make('123456'),
            'phone' => '0987000111',
            'roles' => 'customer',
            'status' => 1,
        ]);

        $product = Product::where('status', 1)->first();
        $post = Post::where('status', 1)->first();
        $table = Table::where('status', 1)->first();

        $publicUrls = [
            route('site.home'),
            route('site.product'),
            route('site.product.gridview'),
            route('site.product.quick_search', ['q' => 'lau']),
            route('site.blog'),
            route('site.news'),
            route('site.image'),
            route('site.contact'),
            route('site.about'),
            route('site.cart'),
            route('site.booking'),
            route('site.chinhsach.dksd'),
            route('site.chinhsach.csbm'),
            route('site.chinhsach.csvc'),
            route('site.chinhsach.attp'),
            route('site.chinhsach.cslh'),
            route('site.login'),
            route('site.register'),
            route('site.forgot_password'),
            route('chatbot.suggestions'),
        ];

        if ($product) {
            $publicUrls[] = route('site.product.detail', $product->slug);
        }
        if ($post) {
            $publicUrls[] = route('site.blog.detail', $post->slug);
        }
        if ($table) {
            $publicUrls[] = route('site.table.scan', ['id' => $table->id, 'token' => $table->getQrToken()]);
        }

        foreach ($publicUrls as $url) {
            $res = $this->get($url);
            $this->assertLessThan(500, $res->getStatusCode(), "Frontend public route failed with 5xx: {$url}");
        }

        $customerUrls = [
            route('site.orders'),
            route('site.favorites'),
            route('site.profile'),
            route('site.notifications.feed'),
            route('site.cart.liveData'),
            route('site.cart.availableTables'),
        ];

        foreach ($customerUrls as $url) {
            $res = $this->actingAs($customer)->get($url);
            $this->assertLessThan(500, $res->getStatusCode(), "Customer route failed with 5xx: {$url}");
        }
    }

    public function test_all_admin_pages_and_pos_endpoints_render_without_server_errors(): void
    {
        $admin = User::where('roles', 'admin')->where('status', 1)->firstOrFail();
        $table = Table::where('status', 1)->first();
        $order = Order::whereNull('deleted_at')->latest('id')->first();

        $adminUrls = [
            route('admin.dashboard'),
            route('admin.dashboard', ['type' => '7day']),
            route('admin.dashboard', ['type' => '30day']),
            route('admin.dashboard', ['type' => '12month']),
            route('admin.order.index'),
            route('admin.table-order.index'),
            route('admin.table-order.checkNewOrders'),
            route('admin.booking.index'),
            route('admin.notifications.latest'),
            route('admin.order-history.index'),
            route('admin.inquiry.index'),
            route('admin.product.index'),
            route('admin.product.create'),
            route('admin.category.index'),
            route('admin.import-goods.index'),
            route('admin.brand.index'),
            route('admin.banner.index'),
            route('admin.blog.index'),
            route('admin.topic.index'),
            route('admin.image.index'),
            route('admin.contact.index'),
            route('admin.user.index'),
            route('admin.user.customers'),
            route('admin.user.employees'),
            route('admin.keyword.index'),
            route('admin.menu.index'),
            route('admin.table.index'),
            route('admin.setting.index'),
        ];

        if ($order) {
            $adminUrls[] = route('admin.order.orderdetail', $order->id);
            $adminUrls[] = route('admin.order.printorder', $order->id);
        }

        if ($table) {
            $adminUrls[] = route('admin.table.qr', $table->id);
            $adminUrls[] = route('admin.table.dishes', $table->id);
            $adminUrls[] = route('admin.table-order.order', $table->id);
            $adminUrls[] = route('admin.table-order.getOrderDetails', $table->id);

            $tableOrder = Order::where('table_id', $table->id)
                ->whereNull('deleted_at')
                ->whereIn('status', [0, 1])
                ->first();
            if ($tableOrder) {
                $adminUrls[] = route('admin.table-order.payment', $table->id);
            }
        }

        foreach ($adminUrls as $url) {
            $res = $this->actingAs($admin)->get($url);
            $this->assertLessThan(500, $res->getStatusCode(), "Admin route failed with 5xx: {$url}");
        }
    }
}
