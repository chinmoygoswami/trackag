<?php

namespace Tests\Unit;

use App\Services\TripDistance;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

class TripDistanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        restore_error_handler();
        restore_exception_handler();
    }

    public function test_approval_distance_uses_odometer_readings(): void
    {
        $this->assertSame(125.5, (new TripDistance)->fromOdometer('1000', '1125.5'));
    }

    public function test_zero_starting_reading_is_valid(): void
    {
        $this->assertSame(25.0, (new TripDistance)->fromOdometer('0', '25'));
    }

    public function test_reverse_readings_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new TripDistance)->fromOdometer('1125', '1000');
    }

    public function test_missing_readings_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new TripDistance)->fromOdometer(null, '1000');
    }

    public function test_approval_does_not_read_or_overwrite_gps_distance(): void
    {
        foreach (['TripController.php', 'Api/TripController.php'] as $file) {
            $source = file_get_contents(__DIR__.'/../../app/Http/Controllers/'.$file);
            $approval = explode('    public function approve(', $source)[1];
            $approval = explode('    public function ', $approval)[0];
            $this->assertStringNotContainsString('calculateDistanceFromLogs', $approval);
            $this->assertStringNotContainsString("'total_distance_km'", $approval);
            $this->assertStringContainsString('fromOdometer', $approval);
        }
    }
}
