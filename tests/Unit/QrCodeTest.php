<?php

namespace Tests\Unit;

use App\Support\QrCode;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QrCodeTest extends TestCase
{
    public function test_matrix_is_square_with_finder_patterns_in_three_corners(): void
    {
        $matrix = QrCode::matrix('hello');
        $size = count($matrix);

        $this->assertSame(21, $size);

        foreach ($matrix as $row) {
            $this->assertCount($size, $row);
        }

        // Tiga finder pattern 7x7 punya sudut luar gelap dan perbatasan dalam terang.
        foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as [$row, $column]) {
            $this->assertTrue($matrix[$row][$column]);
            $this->assertTrue($matrix[$row + 3][$column + 3]);
            $this->assertFalse($matrix[$row + 1][$column + 1]);
        }
    }

    public function test_version_grows_with_text_length_and_is_deterministic(): void
    {
        $short = QrCode::matrix(str_repeat('a', 10));
        $medium = QrCode::matrix(str_repeat('a', 60));
        $long = QrCode::matrix(str_repeat('a', 180));

        $this->assertSame(21, count($short));
        $this->assertSame(33, count($medium));
        $this->assertSame(49, count($long));
        $this->assertSame($short, QrCode::matrix(str_repeat('a', 10)));
    }

    public function test_svg_output_contains_vector_path_and_dimensions(): void
    {
        $svg = QrCode::svg('http://localhost:8081/order/abcdef', 8, 4);

        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('<path d="M', $svg);
        $this->assertStringContainsString('viewBox="0 0 ', $svg);
    }

    public function test_text_longer_than_available_capacity_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        QrCode::matrix(str_repeat('x', 300));
    }
}
