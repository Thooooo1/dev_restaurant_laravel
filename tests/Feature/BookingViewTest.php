<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingViewTest extends TestCase
{
    public function test_booking_page_renders_vietnamese_date_and_24h_time_format(): void
    {
        $response = $this->get(route('site.booking'));

        $response->assertStatus(200);
        $response->assertSee('Đặt Bàn Giữ Chỗ');
        $response->assertSee('value="' . date('d/m/Y') . '"', false);
        $response->assertSee('<option value="18:30" selected>', false);
        $response->assertSee('pb-36', false);
    }

    public function test_booking_store_accepts_vietnamese_dd_mm_yyyy_date(): void
    {
        $tomorrowVn = Carbon::tomorrow()->format('d/m/Y');

        $response = $this->post(route('site.booking.store'), [
            'name' => 'Nguyễn Văn Kiểm Thử',
            'phone' => '0987654321',
            'email' => 'booking_test@example.com',
            'number_of_people' => 4,
            'booking_date' => $tomorrowVn,
            'booking_time' => '18:30',
            'note' => 'Bàn yên tĩnh',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas((new \App\Models\Booking())->getTable(), [
            'phone' => '0987654321',
            'booking_date' => Carbon::tomorrow()->format('Y-m-d'),
            'booking_time' => '18:30',
        ]);
    }
}
