<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthRedirectTest extends TestCase
{
    use DatabaseTransactions;

    public function test_authenticated_users_visiting_login_pages_are_redirected_cleanly(): void
    {
        $customer = User::create([
            'username' => 'auth_cust_' . uniqid(),
            'fullname' => 'Customer Auth',
            'password' => Hash::make('123456'),
            'phone' => '0989111222',
            'roles' => 'customer',
            'status' => 1,
        ]);

        $admin = User::where('roles', 'admin')->where('status', 1)->first() ?? User::create([
            'username' => 'auth_admin_' . uniqid(),
            'fullname' => 'Admin Auth',
            'password' => Hash::make('123456'),
            'phone' => '0989111333',
            'roles' => 'admin',
            'admin_lever' => 1,
            'status' => 1,
        ]);

        $this->actingAs($customer)
            ->get(route('site.login'))
            ->assertRedirect(route('site.home'));

        $this->actingAs($admin)
            ->get(route('site.login'))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($admin)
            ->get(route('admin.login'))
            ->assertRedirect(route('admin.dashboard'));

        // Submitting login with redirect=/dang-nhap must never loop back onto /dang-nhap
        $this->post(route('site.dologin'), [
            'phone' => $customer->username,
            'password' => '123456',
            'redirect' => '/dang-nhap',
        ])->assertRedirect(route('site.home'));
    }
}
