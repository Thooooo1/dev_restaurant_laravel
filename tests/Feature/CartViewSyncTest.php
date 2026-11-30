<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CartViewSyncTest extends TestCase
{
    private function createCustomer(): User
    {
        return User::create([
            'username' => 'test_customer_' . uniqid(),
            'fullname' => 'Khách Hàng Kiểm Thử',
            'password' => Hash::make('123456'),
            'phone' => '0988888888',
            'roles' => 'customer',
            'status' => 1,
        ]);
    }

    public function test_delivery_cart_displays_pricing_service_shipping_without_nested_forms_or_dead_coupon(): void
    {
        $customer = $this->createCustomer();
        $product = Product::findOrFail(1);
        $product->update([
            'price_buy' => 200000,
            'price_sale' => 200000,
            'status' => 1,
            'qty' => 20,
        ]);

        // 1. Below free-shipping threshold (200.000đ -> shipping 25.000đ, total 225.000đ)
        $response = $this->actingAs($customer)
            ->withSession([
                'cart_' . $customer->id => [
                    $product->id => [
                        'id' => $product->id,
                        'name' => $product->name,
                        'slug' => $product->slug,
                        'price' => 200000,
                        'qty' => 1,
                        'image' => $product->image,
                        'discount' => 0,
                    ],
                ],
            ])
            ->get(route('site.cart'));

        $response->assertStatus(200);
        $response->assertSee('Giỏ Hàng Giao Tận Nơi');
        $response->assertSee('200.000₫');
        $response->assertSee('25.000₫');
        $response->assertSee('225.000₫');
        $response->assertDontSee('apply_discount');
        $response->assertDontSee('action="' . route('site.updatecart') . '"', false);

        // 2. Above free-shipping threshold (600.000đ -> Miễn phí (0₫), total 600.000đ)
        $responseFree = $this->actingAs($customer)
            ->withSession([
                'cart_' . $customer->id => [
                    $product->id => [
                        'id' => $product->id,
                        'name' => $product->name,
                        'slug' => $product->slug,
                        'price' => 200000,
                        'qty' => 3,
                        'image' => $product->image,
                        'discount' => 0,
                    ],
                ],
            ])
            ->get(route('site.cart'));

        $responseFree->assertStatus(200);
        $responseFree->assertSee('Miễn phí (0₫)');
        $responseFree->assertSee('600.000₫');
    }

    public function test_update_qty_ajax_and_delcart_persist_to_cart_view(): void
    {
        $customer = $this->createCustomer();
        $product = Product::findOrFail(1);
        $product->update([
            'price_buy' => 200000,
            'price_sale' => 200000,
            'status' => 1,
            'qty' => 20,
        ]);

        $sessionCart = [
            $product->id => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'price' => 200000,
                'qty' => 1,
                'image' => $product->image,
                'discount' => 0,
            ],
        ];

        $ajax = $this->actingAs($customer)
            ->withSession(['cart_' . $customer->id => $sessionCart])
            ->postJson(route('site.cart.updateQtyAjax'), [
                'id' => $product->id,
                'qty' => 3,
            ]);

        $ajax->assertStatus(200)
            ->assertJson([
                'success' => true,
                'count' => 3,
                'subtotal' => 600000,
                'shipping_fee' => 0,
                'total' => 600000,
            ]);

        // Persisted in /gio-hang reload
        $this->actingAs($customer)
            ->get(route('site.cart'))
            ->assertStatus(200)
            ->assertSee('600.000₫')
            ->assertSee('Miễn phí (0₫)');

        // Standalone remove form deletes item cleanly
        $this->actingAs($customer)
            ->post(route('site.delcart', $product->id))
            ->assertRedirect();

        $this->actingAs($customer)
            ->get(route('site.cart'))
            ->assertStatus(200)
            ->assertSee('Giỏ Hàng Trống');
    }
}
