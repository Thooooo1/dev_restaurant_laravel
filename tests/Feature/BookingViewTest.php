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

    public function test_admin_pos_table_index_renders_cleanly_with_reserved_table_booking(): void
    {
        $admin = \App\Models\User::where('roles', 'admin')->where('status', 1)->firstOrFail();
        $table = \App\Models\Table::where('status', 1)->firstOrFail();

        $booking = \App\Models\Booking::create([
            'name' => 'Khách Đặt Trước POS',
            'email' => 'pos_booking@example.com',
            'phone' => '0981234567',
            'number_of_people' => 4,
            'booking_date' => Carbon::today()->format('Y-m-d'),
            'booking_time' => '19:00',
            'status' => 2,
            'table_id' => $table->id,
        ]);

        try {
            $response = $this->actingAs($admin)->get(route('admin.table-order.index'));
            $response->assertStatus(200);
        } finally {
            $booking->delete();
        }
    }
}
