<?php

namespace Tests\Unit;

use App\Services\ProductContentFormatter;
use PHPUnit\Framework\TestCase;

class ProductContentFormatterTest extends TestCase
{
    public function test_formats_structured_heading_description_without_duplicate_heading_or_emojis(): void
    {
        $html = '<h3>Giới thiệu Món: Chân Giò Hầm Nấm Đông Côn và Đông Trùng 🍲</h3>'
            . '<p>Chân giò hầm nấm đông côn và đông trùng là một món ăn giàu dinh dưỡng.</p>'
            . '<h4>Thành Phần</h4>'
            . '<p>Món chân giò hầm này sử dụng chân giò lợn tươi ngon, nấm đông côn và đông trùng hạ thảo, kết hợp với các gia vị như hành, tỏi, nước mắm, muối, và tiêu.</p>'
            . '<h4>Số Lượng Người Ăn</h4>'
            . '<p>Món ăn này có thể phục vụ cho từ 4 đến 6 người.</p>'
            . '<h4>Thời Gian Hoàn Tất Món</h4>'
            . '<p>Thời gian chuẩn bị và hoàn tất món khoảng 1 đến 1,5 giờ.</p>'
            . '<p>Thịt chân giò mềm, nước hầm đậm đà mang lại sự hài lòng cho cả gia đình.</p>';

        $result = (new ProductContentFormatter())->format($html, 'Chân giò hầm nấm đông cô + đông trùng');

        $this->assertFalse($result['empty']);
        $this->assertTrue($result['structured']);
        $this->assertSame('Chân giò hầm nấm đông côn và đông trùng là một món ăn giàu dinh dưỡng.', $result['intro']);
        $this->assertSame('4–6 người', $result['serving']);
        $this->assertSame('60–90 phút', $result['prep_time']);
        $this->assertContains('Chân giò lợn tươi ngon', $result['ingredients']);
        $this->assertContains('Nấm đông côn', $result['ingredients']);
        $this->assertContains('Đông trùng hạ thảo', $result['ingredients']);
        $this->assertSame('Thịt chân giò mềm, nước hầm đậm đà mang lại sự hài lòng cho cả gia đình.', $result['flavor']);
    }

    public function test_formats_inline_labeled_paragraphs_and_strips_emojis(): void
    {
        $html = '<h3>Giới thiệu món chân gà nướng sa tế</h3>'
            . '<p><strong>Thông tin</strong>: Chân gà nướng sa tế đậm đà cay nồng. 🔥</p>'
            . '<p><strong>Thành phần</strong>: Món ăn này được làm từ chân gà tươi ngon, ướp cùng sa tế, tỏi, hành, và nhiều gia vị khác. Khi nướng, chân gà dậy mùi thơm, màu vàng ruộm.</p>'
            . '<p><strong>Số lượng người ăn</strong>: Thường phục vụ từ 2-4 người.</p>'
            . '<p><strong>Thời gian hoàn tất món</strong>: Khoảng 30-40 phút.</p>';

        $result = (new ProductContentFormatter())->format($html, 'Chân gà nướng sa tế');

        $this->assertTrue($result['structured']);
        $this->assertSame('Chân gà nướng sa tế đậm đà cay nồng.', $result['intro']);
        $this->assertSame('2–4 người', $result['serving']);
        $this->assertSame('30–40 phút', $result['prep_time']);
        $this->assertContains('Chân gà tươi ngon', $result['ingredients']);
        $this->assertSame('Khi nướng, chân gà dậy mùi thơm, màu vàng ruộm.', $result['flavor']);
    }

    public function test_formats_dense_prose_description(): void
    {
        $html = '<h3>Giới thiệu món Đậu Rán Giòn</h3>'
            . '<p>Đậu rán giòn là món ăn hấp dẫn cho mọi bữa cơm. Thành phần chính của món ăn bao gồm đậu phụ, bột chiên giòn, hành lá và gia vị. Món ăn này thường dành cho 2-4 người. Thời gian hoàn tất món chỉ khoảng 15-20 phút. Hương vị giòn rụm khiến bạn khó quên.</p>';

        $result = (new ProductContentFormatter())->format($html, 'Đậu rán giòn');

        $this->assertTrue($result['structured']);
        $this->assertSame('Đậu rán giòn là món ăn hấp dẫn cho mọi bữa cơm.', $result['intro']);
        $this->assertSame('2–4 người', $result['serving']);
        $this->assertSame('15–20 phút', $result['prep_time']);
        $this->assertContains('Đậu phụ', $result['ingredients']);
        $this->assertSame('Hương vị giòn rụm khiến bạn khó quên.', $result['flavor']);
    }

    public function test_handles_empty_and_custom_unrecognized_html(): void
    {
        $formatter = new ProductContentFormatter();

        $emptyResult = $formatter->format('   ', 'Món mới');
        $this->assertTrue($emptyResult['empty']);
        $this->assertFalse($emptyResult['structured']);

        $customResult = $formatter->format('<h3>Nguồn gốc đặc biệt</h3><p>Công thức gia truyền từ vùng cao.</p>', 'Món đặc sản');
        $this->assertFalse($customResult['empty']);
        $this->assertFalse($customResult['structured']);
        $this->assertStringContainsString('Nguồn gốc đặc biệt', $customResult['fallback_html']);
    }
}
